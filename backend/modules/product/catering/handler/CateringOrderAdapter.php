<?php
declare(strict_types=1);

namespace modules\product\catering\handler;

use crmeb\trade\order\type\BaseOrderTypeAdapter;
use think\facade\Db;

/**
 * 餐饮订单流转适配器（source_type=catering_order）
 * 中台状态映射自 eb_catering_order.status；按钮不含发货物流（方案 1.5）
 */
class CateringOrderAdapter extends BaseOrderTypeAdapter
{
    protected function defineStatusTree(): array
    {
        return [];
    }

    public function resolveStatusCode(array $sourceOrder): string
    {
        $status = (string)($sourceOrder['status'] ?? 'processing');
        $map = [
            'held'           => 'pending_payment',
            'pending_payment' => 'pending_payment',
            'processing'     => 'processing',
            'ready'          => 'pending_review',
            'finished'       => 'completed',
            'canceled'       => 'canceled',
        ];
        return $map[$status] ?? 'processing';
    }

    public function resolvePayStatus(array $sourceOrder): int
    {
        $paid = (string)($sourceOrder['paid_amount'] ?? '0.00');
        $refund = (string)($sourceOrder['refund_amount'] ?? '0.00');
        if (bccomp($refund, '0', 2) > 0) {
            return 3;
        }
        return bccomp($paid, '0', 2) > 0 ? 1 : 0;
    }

    public function resolveRefundStatus(array $sourceOrder): int
    {
        $refund = (string)($sourceOrder['refund_amount'] ?? '0.00');
        return bccomp($refund, '0', 2) > 0 ? 2 : 0;
    }

    public function resolveBusinessStatus(array $sourceOrder): ?array
    {
        return ['ext_status' => (string)($sourceOrder['status'] ?? '')];
    }

    /** 按钮：无发货/收货/物流（方案 1.5） */
    public function getStatusButtons(string $statusCode, array $detail = []): array
    {
        return [];
    }

    public function getOrderButtons(array $detail): array
    {
        return [];
    }

    public function getProgress(array $detail): array
    {
        return [];
    }

    /** 扩展状态同步到中台（覆写基类默认） */
    public function syncExt(string $orderNo): void
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->find();
        if (!$order) {
            return;
        }
        $center = Db::name('order_center')->where('order_no', $orderNo)->find();
        if (!$center) {
            return;
        }
        $statusCode = $this->resolveStatusCode($order);
        $data = [
            'pay_status' => $this->resolvePayStatus($order),
        ];
        if ((int)$center['pay_status'] === 0 && $data['pay_status'] > 0) {
            $data['pay_time'] = (int)$order['update_time'];
        }
        // 仅推进展示态，不覆盖售后/退款态
        if (!in_array((string)$center['status_code'], ['canceled', 'refunded', 'after_sale'], true)) {
            app(\app\services\order\OrderCenterServices::class)->syncStatus($orderNo, $statusCode, $data);
        }
    }
}
