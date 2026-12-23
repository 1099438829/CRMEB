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

    /** 进入结账：锁定订单，返回应收明细 */
    public function checkout(string $orderNo, string $couponPrice = '0.00'): array
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
        if (!$order) {
            throw new \think\Exception('订单不存在');
        }
        if (!in_array((string)$order['status'], ['processing', 'ready', 'held'], true)) {
            throw new \think\Exception('订单当前状态不能结账');
        }
        $bill = $this->bill->payable($orderNo, $couponPrice);
        return [
            'order_no'    => $orderNo,
            'total_price' => $bill['total_price'],
            'coupon_price' => $bill['coupon_price'],
            'payable'     => $bill['pay_price'],
            'paid'        => (string)$order['paid_amount'],
            'remaining'   => $this->bill->remaining($orderNo),
        ];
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
                $status = 'paying'; // 付款码扣款走支付网关，回调/查单推进状态（C3 打通后接驱动）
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

    /** 处理中的付款码分笔补偿：超时转 unknown 并告警（查单/撤销在支付网关侧推进） */
    public function compensateScan(): int
    {
        $rows = Db::name('catering_payment')
            ->where('channel', 'scan')->where('status', 'paying')
            ->where('add_time', '<', time() - 120)->select()->toArray();
        foreach ($rows as $row) {
            Db::name('catering_payment')->where('id', (int)$row['id'])
                ->update(['status' => 'unknown', 'update_time' => time()]);
        }
        return count($rows);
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
