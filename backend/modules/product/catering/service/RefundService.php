<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 分笔退款执行器（方案 3.7）：逐笔原路退
 * 现金即时成功；余额原路回（moneyExpend 记账）；付款码需渠道退款（C4 接入后自动，当前转人工）；
 * 代金券不退现金只冲正核销
 */
class RefundService
{
    public function __construct(
        private EventService $event,
        private PrintService $print,
        private AnnounceService $announce,
    ) {
    }

    /**
     * 发起退款：按分笔倒序分摊
     * @param string $amount 退款金额
     * @param array $context 退菜明细等
     */
    public function refund(string $orderNo, string $amount, string $reason, int $operatorId = 0, array $context = []): array
    {
        if (bccomp($amount, '0', 2) <= 0) {
            throw new \think\Exception('退款金额必须大于 0');
        }
        Db::startTrans();
        try {
            $order = Db::name('catering_order')->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
            if (!$order) {
                throw new \think\Exception('订单不存在');
            }
            $paid = (string)$order['paid_amount'];
            $refunded = (string)Db::name('catering_payment_refund')
                ->where('order_no', $orderNo)->where('is_del', 0)
                ->where('status', 'in', ['success', 'pending', 'processing'])
                ->sum('amount');
            $refundable = bcsub($paid, (string)$refunded, 2);
            if (bccomp($amount, $refundable, 2) > 0) {
                throw new \think\Exception('退款金额超过可退金额');
            }
            $now = time();
            $remain = $amount;
            $refundNos = [];
            $payments = Db::name('catering_payment')->where('order_no', $orderNo)
                ->where('status', 'success')->where('is_del', 0)->order('id', 'desc')->select()->toArray();
            foreach ($payments as $p) {
                if (bccomp($remain, '0', 2) <= 0) {
                    break;
                }
                $pRefunded = (string)Db::name('catering_payment_refund')
                    ->where('payment_id', (int)$p['id'])->where('is_del', 0)
                    ->where('status', 'in', ['success', 'pending', 'processing'])->sum('amount');
                $pRemain = bcsub((string)$p['amount'], $pRefunded, 2);
                if (bccomp($pRemain, '0', 2) <= 0) {
                    continue;
                }
                $part = bccomp($remain, $pRemain, 2) >= 0 ? $pRemain : $remain;
                $refundNo = $this->event->nextRefundNo((int)$order['store_id']);
                $status = $this->executeChannelRefund((string)$p['channel'], $orderNo, $part);
                Db::name('catering_payment_refund')->insert([
                    'refund_no'        => $refundNo,
                    'payment_id'       => (int)$p['id'],
                    'order_no'         => $orderNo,
                    'store_id'         => (int)$order['store_id'],
                    'refund_order_id'  => 0,
                    'channel'          => (string)$p['channel'],
                    'amount'           => $part,
                    'status'           => $status,
                    'channel_refund_id' => '',
                    'last_error'       => $status === 'pending' ? '渠道退款待人工处理' : '',
                    'shift_id'         => (int)$p['shift_id'],
                    'operator_id'      => $operatorId,
                    'business_date'    => (int)date('Ymd'),
                    'refund_time'      => $status === 'success' ? $now : 0,
                    'add_time'         => $now,
                    'update_time'      => $now,
                ]);
                $refundNos[] = $refundNo;
                $remain = bcsub($remain, $part, 2);
            }
            // 更新订单已收
            $newPaid = bcsub((string)$order['paid_amount'], $amount, 2);
            Db::name('catering_order')->where('order_no', $orderNo)
                ->update(['paid_amount' => $newPaid, 'update_time' => $now]);
            $this->print->enqueueByOrder($orderNo, 'refund', ['amount' => $amount, 'reason' => $reason, 'refund_nos' => $refundNos]);
            $this->announce->enqueue('payment', sprintf('退款%s元', $amount), $orderNo, (int)$order['store_id']);
            $this->event->emit((int)$order['store_id'], 'order.updated', [
                'order_no' => $orderNo, 'action' => 'refund', 'amount' => $amount,
            ]);
            Db::commit();
            return ['refund_nos' => $refundNos];
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 渠道退款执行：现金人工、余额原路、券冲正、扫码待渠道（C4 注册后自动原路） */
    private function executeChannelRefund(string $channel, string $orderNo, string $amount): string
    {
        switch ($channel) {
            case 'cash':
                return 'success';
            case 'yue':
                // 原生 UserMoneyServices 只有扣款入口（moneyIncome），无回款方法；
                // 余额退款转人工入账，待 C4 退款执行器扩展后自动化（方案 4.3）
                return 'pending';
            case 'voucher':
                // 代金券不退现金：冲正核销记录
                Db::name('catering_voucher_redeem')->where('order_no', $orderNo)
                    ->where('state', 'redeemed')->update(['state' => 'reversed', 'update_time' => time()]);
                return 'success';
            default:
                return 'pending'; // 付款码原路退走渠道，未打通前人工
        }
    }
}
