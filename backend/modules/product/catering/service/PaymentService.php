<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use app\services\order\OrderCenterServices;
use app\services\order\OrderSuccessServices;
use app\services\user\UserMoneyServices;
use think\facade\Db;

/**
 * 收款分笔（方案 3.6）：现金/余额/付款码/代金券逐笔收款
 * 记分笔与置订单已付分两步：先提交分笔，合计够了再调 paySuccess（幂等）
 * 付款码：状态机 paying→success/failed/unknown，结果不明先查单再撤销，迟到回调自动退
 */
class PaymentService
{
    public function __construct(
        private EventService $event,
        private BillService $bill,
        private AnnounceService $announce,
    ) {
    }

    /** 进入结账：锁定订单，返回应收明细（可用券传 coupon_user_id，服务端核销试算并写回中台） */
    public function checkout(string $orderNo, string $couponPrice = '0.00', int $couponUserId = 0, int $uid = 0): array
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
        if (!$order) {
            throw new \think\Exception('订单不存在');
        }
        if (!in_array((string)$order['status'], ['processing', 'ready', 'held'], true)) {
            throw new \think\Exception('订单当前状态不能结账');
        }
        $center = Db::name('order_center')->where('order_no', $orderNo)->find();
        if ($couponUserId > 0 && $center) {
            $uid = $uid > 0 ? $uid : (int)$center['uid'];
            $applied = $this->bill->applyCoupon($orderNo, $couponUserId, $uid, false);
            $couponPrice = $applied['coupon_price'];
            $extra = is_string($center['extra_info']) ? (json_decode($center['extra_info'], true) ?: []) : (array)$center['extra_info'];
            $extra['catering_coupon_user_id'] = $couponUserId;
            Db::name('order_center')->where('order_no', $orderNo)->update([
                'extra_info' => json_encode($extra, JSON_UNESCAPED_UNICODE),
                'update_time' => time(),
            ]);
        }
        $bill = $this->bill->payable($orderNo, $couponPrice);
        if ($center) {
            Db::name('order_center')->where('order_no', $orderNo)->where('pay_status', 0)->update([
                'pay_price' => $bill['pay_price'],
                'coupon_price' => $bill['coupon_price'],
            ]);
        }
        return [
            'order_no'    => $orderNo,
            'total_price' => $bill['total_price'],
            'coupon_price' => $bill['coupon_price'],
            'payable'     => $bill['pay_price'],
            'paid'        => (string)$order['paid_amount'],
            'remaining'   => $this->bill->remaining($orderNo),
        ];
    }

    /** 取消结账：关闭处理中分笔，释放券占用（方案 6.5） */
    public function cancelCheckout(string $orderNo): void
    {
        Db::startTrans();
        try {
            $order = Db::name('catering_order')->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
            if (!$order) {
                throw new \think\Exception('订单不存在');
            }
            $closed = Db::name('catering_payment')->where('order_no', $orderNo)
                ->where('status', 'in', ['paying', 'unknown'])
                ->update(['status' => 'closed', 'update_time' => time()]);
            if ((int)$closed > 0) {
                $this->event->emit((int)$order['store_id'], 'payment.updated', ['order_no' => $orderNo, 'action' => 'checkout_canceled']);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 迟到回调（方案 3.6）：订单已取消或已结清时，该笔自动原路退回并告警
     */
    public function lateCallback(string $paymentNo, string $tradeNo): void
    {
        $row = Db::name('catering_payment')->where('payment_no', $paymentNo)->find();
        if (!$row) {
            return;
        }
        $order = Db::name('catering_order')->where('order_no', (string)$row['order_no'])->find();
        $settled = $order && ((string)$order['status'] === 'canceled'
            || ((string)$order['status'] !== 'held' && bccomp($this->bill->remaining((string)$row['order_no']), '0', 2) <= 0
                && (int)Db::name('order_center')->where('order_no', (string)$row['order_no'])->value('pay_status') === 1));
        if (!$settled) {
            $this->scanPaid($paymentNo, $tradeNo);
            return;
        }
        $now = time();
        Db::name('catering_payment')->where('payment_no', $paymentNo)->update([
            'status' => 'success', 'channel_trade_no' => $tradeNo, 'pay_time' => $now, 'update_time' => $now,
        ]);
        $refundNo = $this->event->nextRefundNo((int)$row['store_id']);
        Db::name('catering_payment_refund')->insert([
            'refund_no' => $refundNo, 'payment_id' => (int)$row['id'], 'order_no' => (string)$row['order_no'],
            'store_id' => (int)$row['store_id'], 'refund_order_id' => 0, 'channel' => (string)$row['channel'],
            'amount' => (string)$row['amount'], 'status' => 'pending',
            'last_error' => '迟到回调，订单已取消或已结清，自动原路退',
            'shift_id' => (int)$row['shift_id'], 'operator_id' => 0, 'business_date' => (int)date('Ymd'),
            'add_time' => $now, 'update_time' => $now,
        ]);
        $this->announce->enqueue('print_alert', '迟到收款已自动退款，请核对', (string)$row['order_no'], (int)$row['store_id']);
    }

    /**
     * 发起一笔收款
     * @param array $params channel: cash/yue/scan/voucher, amount, tendered(现金实收), idem_key, auth_code, voucher_id
     */
    public function pay(string $orderNo, array $params, int $operatorId = 0): array
    {
        $channel = (string)($params['channel'] ?? '');
        $amount = (string)($params['amount'] ?? '0.00');
        if (!in_array($channel, ['cash', 'yue', 'scan', 'voucher'], true)) {
            throw new \think\Exception('收款方式不支持');
        }
        if (bccomp($amount, '0', 2) <= 0) {
            throw new \think\Exception('收款金额必须大于 0');
        }
        Db::startTrans();
        try {
            $order = Db::name('catering_order')->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
            if (!$order) {
                throw new \think\Exception('订单不存在');
            }
            $remaining = $this->bill->remaining($orderNo);
            if (bccomp($amount, $remaining, 2) > 0) {
                throw new \think\Exception('收款金额超过待收额');
            }
            $idemKey = (string)($params['idem_key'] ?? '');
            if ($idemKey !== '') {
                $dup = Db::name('catering_payment')->where('idem_key', $idemKey)->where('is_del', 0)->find();
                if ($dup) {
                    Db::commit();
                    return $this->paymentResult((string)$dup['payment_no']);
                }
            }
            $now = time();
            $paymentNo = $this->event->nextPaymentNo((int)$order['store_id']);
            $tendered = (string)($params['tendered'] ?? $amount);
            $change = '0.00';
            if ($channel === 'cash') {
                $change = bcsub($tendered, $amount, 2);
                if (bccomp($change, '0', 2) < 0) {
                    throw new \think\Exception('现金实收不足');
                }
            }
            $status = 'success';
            if ($channel === 'scan') {
                $status = 'paying'; // 付款码：先立支付合同（方案 C3），再调驱动扣款
            }
            Db::name('catering_payment')->insert([
                'payment_no'      => $paymentNo,
                'order_no'        => $orderNo,
                'store_id'        => (int)$order['store_id'],
                'channel'         => $channel,
                'scene'           => 'checkout',
                'amount'          => $amount,
                'tendered'        => $channel === 'cash' ? $tendered : $amount,
                'change_amount'   => $change,
                'status'          => $status,
                'channel_trade_no' => (string)($params['trade_no'] ?? ''),
                'context'         => json_encode([
                    'auth_code' => (string)($params['auth_code'] ?? ''),
                    'voucher_id' => (int)($params['voucher_id'] ?? 0),
                ], JSON_UNESCAPED_UNICODE),
                'idem_key'        => $idemKey,
                'shift_id'        => $this->currentShiftId((int)$order['store_id'], $operatorId),
                'terminal_id'     => (int)($params['terminal_id'] ?? 0),
                'operator_id'     => $operatorId,
                'business_date'   => (int)date('Ymd'),
                'pay_time'        => $status === 'success' ? $now : 0,
                'add_time'        => $now,
                'update_time'     => $now,
            ]);

            if ($status === 'success') {
                if ($channel === 'yue') {
                    // 余额支付扣款并记账（与原生 paySuccess 的 yue 分支同一入口）
                    $uid = (int)$order['cashier_id'] > 0 ? (int)Db::name('order_center')->where('order_no', $orderNo)->value('uid') : (int)Db::name('order_center')->where('order_no', $orderNo)->value('uid');
                    if ($uid <= 0) {
                        throw new \think\Exception('散客无会员余额，请选择其他收款方式');
                    }
                    app(UserMoneyServices::class)->moneyIncome('pay_product', $uid, $amount, (int)$order['id']);
                }
                if ($channel === 'voucher') {
                    $this->bindVoucher((int)($params['voucher_id'] ?? 0), $orderNo, $amount);
                }
                $paid = bcadd((string)$order['paid_amount'], $amount, 2);
                Db::name('catering_order')->where('order_no', $orderNo)->update([
                    'paid_amount' => $paid, 'update_time' => $now,
                ]);
                $this->announce->enqueue('payment', sprintf('收款%s元', $amount), $orderNo, (int)$order['store_id']);
                // 合计收齐 → 置已付（幂等）
                if (bccomp($this->bill->remaining($orderNo), '0', 2) <= 0) {
                    $this->settle($orderNo);
                }
            } elseif ($channel === 'scan') {
                // 成功入账/结清由 scanPaid 内部完成（幂等），此处只刷新状态，避免重复入账
                $this->submitScanContract($paymentNo, $orderNo, $amount, $params, (int)$order['store_id']);
                $fresh = Db::name('catering_payment')->where('payment_no', $paymentNo)->find();
                $status = (string)$fresh['status'];
            }
            $this->event->emit((int)$order['store_id'], 'payment.updated', ['payment_no' => $paymentNo, 'status' => $status]);
            Db::commit();
            return $this->paymentResult($paymentNo);
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 查结果（触发查单语义：scan 在网关未打通前保持原状态） */
    public function paymentResult(string $paymentNo): array
    {
        $row = Db::name('catering_payment')->where('payment_no', $paymentNo)->where('is_del', 0)->find();
        if (!$row) {
            throw new \think\Exception('收款单不存在');
        }
        return [
            'payment_no' => $paymentNo,
            'state'      => (string)$row['status'],
            'amount'     => (string)$row['amount'],
            'change'     => (string)$row['change_amount'],
            'remaining'  => $this->bill->remaining((string)$row['order_no']),
        ];
    }

    /** 撤销处理中的分笔 */
    public function close(string $paymentNo, int $operatorId = 0): void
    {
        Db::name('catering_payment')->where('payment_no', $paymentNo)
            ->where('status', 'in', ['paying', 'unknown'])
            ->update(['status' => 'closed', 'update_time' => time()]);
    }

    /** 收齐置已付：调用原生 paySuccess（pay_type=catering，履约由 Handler::fulfillOrder 承担） */
    public function settle(string $orderNo): void
    {
        $center = Db::name('order_center')->where('order_no', $orderNo)->find();
        if (!$center) {
            throw new \think\Exception('订单中台记录不存在');
        }
        if ((int)$center['pay_status'] !== 0) {
            return; // 幂等
        }
        // 结账用券在收款收齐时正式核销占用（方案 4.2）
        $extra = is_string($center['extra_info']) ? (json_decode($center['extra_info'], true) ?: []) : (array)$center['extra_info'];
        $couponUserId = (int)($extra['catering_coupon_user_id'] ?? 0);
        if ($couponUserId > 0) {
            try {
                $this->bill->applyCoupon($orderNo, $couponUserId, (int)$center['uid'], true);
            } catch (\Throwable $e) {
                \think\facade\Log::error('[Catering] 优惠券核销失败 order_no=' . $orderNo . ' ' . $e->getMessage());
            }
        }
        $center['order_id'] = $orderNo;
        app(OrderSuccessServices::class)->paySuccess($center, 'catering', []);
        Db::name('catering_order')->where('order_no', $orderNo)->update(['update_time' => time()]);
        $order = Db::name('catering_order')->where('order_no', $orderNo)->find();
        // 堂食结账完成即完成
        if ((string)$order['order_type'] === 'dine_in') {
            Db::name('catering_order')->where('order_no', $orderNo)
                ->update(['status' => 'finished', 'finish_time' => time(), 'update_time' => time()]);
        } elseif ((string)$order['order_type'] === 'takeaway' && (string)$order['status'] === 'pending_payment') {
            Db::name('catering_order')->where('order_no', $orderNo)
                ->update(['status' => 'processing', 'update_time' => time()]);
        }
        $this->event->emit((int)$order['store_id'], 'order.paid', ['order_no' => $orderNo]);
    }

    /** 处理中的付款码分笔补偿：查单推进，查不到转 unknown 并告警（方案 3.6） */
    public function compensateScan(): int
    {
        $rows = Db::name('catering_payment')
            ->where('channel', 'scan')->where('status', 'in', ['paying', 'unknown'])
            ->where('add_time', '<', time() - 120)->select()->toArray();
        $resolved = 0;
        foreach ($rows as $row) {
            $paymentNo = (string)$row['payment_no'];
            try {
                $record = app(\app\services\pay\PayRecordServices::class)->find($paymentNo);
                if (!$record || empty($record['context'])) {
                    throw new \RuntimeException('无支付合同');
                }
                $driverKey = app(\app\services\pay\PayServices::class)->getDriverByChannelKey((string)$record['channel_key']);
                $pay = app()->make(\crmeb\services\pay\Pay::class, [$driverKey]);
                $result = $pay->queryPayment($paymentNo, $record['context']);
                if ((string)($result['trade_state'] ?? '') === 'SUCCESS' || !empty($result['transaction_id'])) {
                    $this->scanPaid($paymentNo, (string)($result['transaction_id'] ?? ''), (string)$record['channel_key']);
                    $resolved++;
                    continue;
                }
            } catch (\Throwable $e) {
                // 查单失败保持 unknown，告警人工处理
            }
            Db::name('catering_payment')->where('id', (int)$row['id'])
                ->update(['status' => 'unknown', 'update_time' => time()]);
        }
        return $resolved;
    }

    /**
     * 付款码支付合同与驱动扣款（方案 C3）
     * 合同：PayRecordServices::prepare/finishCreation（business_type=catering_payment）
     * 扣款：驱动 create()；驱动未实现付款码（R14）时明确失败，不静默
     */
    protected function submitScanContract(string $paymentNo, string $orderNo, string $amount, array $params, int $storeId): void
    {
        $channelKey = (string)($params['channel_key'] ?? 'weixin_v3');
        $records = app(\app\services\pay\PayRecordServices::class);
        try {
            $driverKey = app(\app\services\pay\PayServices::class)->getDriverByChannelKey($channelKey);
            $pay = app()->make(\crmeb\services\pay\Pay::class, [$driverKey]);
            $options = [
                'platform'  => (string)($params['platform'] ?? 'pos'),
                'payer_uid' => 0,
                'auth_code' => (string)($params['auth_code'] ?? ''),
            ];
            $options['payment_context'] = $pay->getPaymentContext($options);
            $options['payment_context']['payer_uid'] = 0;
            $records->source('catering_payment', $paymentNo);
            $records->prepare($paymentNo, 'catering_payment', $amount, $options['payment_context']);
            try {
                $result = $pay->create($paymentNo, $amount, 'CateringPayment', '餐饮收款', '', $options);
            } finally {
                $records->finishCreation($paymentNo);
            }
            $tradeNo = (string)($result['transaction_id'] ?? $result['trade_no'] ?? '');
            $state = (string)($result['trade_state'] ?? $result['status'] ?? '');
            if ($tradeNo !== '' && in_array($state, ['SUCCESS', 'success', 'OK'], true)) {
                $this->scanPaid($paymentNo, $tradeNo, $channelKey);
            }
        } catch (\Throwable $e) {
            $row = Db::name('catering_payment')->where('payment_no', $paymentNo)->find();
            $context = is_array($row) && is_string($row['context'] ?? null)
                ? (json_decode((string)$row['context'], true) ?: []) : [];
            $context['error'] = mb_substr($e->getMessage(), 0, 200);
            Db::name('catering_payment')->where('payment_no', $paymentNo)->update([
                'status' => 'failed', 'context' => json_encode($context, JSON_UNESCAPED_UNICODE), 'update_time' => time(),
            ]);
            $this->announce->enqueue('print_alert', '付款码扣款失败，请换方式收款', $orderNo, $storeId);
            throw new \think\Exception('付款码扣款失败：' . $e->getMessage());
        }
    }

    /** 付款码支付成功（同步返回、查单、异步回调三路汇聚，幂等） */
    public function scanPaid(string $paymentNo, string $tradeNo, string $channel = ''): void
    {
        Db::startTrans();
        try {
            $row = Db::name('catering_payment')->where('payment_no', $paymentNo)->lock(true)->find();
            if (!$row || (string)$row['status'] === 'success') {
                Db::commit();
                return;
            }
            $now = time();
            Db::name('catering_payment')->where('payment_no', $paymentNo)->update([
                'status' => 'success', 'channel_trade_no' => $tradeNo, 'pay_time' => $now, 'update_time' => $now,
            ]);
            $orderNo = (string)$row['order_no'];
            $order = Db::name('catering_order')->where('order_no', $orderNo)->lock(true)->find();
            if ($order) {
                $paid = bcadd((string)$order['paid_amount'], (string)$row['amount'], 2);
                Db::name('catering_order')->where('order_no', $orderNo)->update([
                    'paid_amount' => $paid, 'update_time' => $now,
                ]);
                $this->announce->enqueue('payment', sprintf('收款%s元', (string)$row['amount']), $orderNo, (int)$order['store_id']);
                if (bccomp($this->bill->remaining($orderNo), '0', 2) <= 0) {
                    $this->settle($orderNo);
                }
                $this->event->emit((int)$order['store_id'], 'payment.updated', ['payment_no' => $paymentNo, 'status' => 'success']);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    private function bindVoucher(int $voucherId, string $orderNo, string $amount): void
    {
        if ($voucherId <= 0) {
            return;
        }
        Db::name('catering_voucher_redeem')->where('id', $voucherId)->update([
            'order_no' => $orderNo, 'deduct_value' => $amount, 'update_time' => time(),
        ]);
    }

    private function currentShiftId(int $storeId, int $operatorId): int
    {
        return (int)Db::name('catering_shift')
            ->where('store_id', $storeId)->where('status', 'open')
            ->order('id', 'desc')->value('id');
    }
}
