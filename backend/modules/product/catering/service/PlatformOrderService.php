<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 外卖平台订单（方案 3.9 / 5.8）：推单去重、自动接单策略、履约回传
 */
class PlatformOrderService
{
    public function __construct(
        private PlatformAdapter $adapter,
        private OrderService $order,
        private AnnounceService $announce,
        private EventService $event,
    ) {
    }

    /**
     * 推单接入（回调与轮询补漏共用）：(platform, platform_order_id) 唯一去重
     */
    public function ingest(string $platform, array $raw): ?string
    {
        $data = $this->adapter->normalizeOrder($platform, $raw);
        $platformOrderId = (string)$data['platform_order_id'];
        if ($platformOrderId === '') {
            throw new \think\Exception('平台订单号缺失');
        }
        $exists = Db::name('catering_platform_order')
            ->where('platform', $platform)->where('platform_order_id', $platformOrderId)->find();
        if ($exists) {
            return (string)$exists['order_no'] ?: null; // 幂等
        }
        $shop = Db::name('catering_platform_shop')
            ->where('platform', $platform)->where('platform_shop_id', (string)$data['shop_id'])
            ->where('is_del', 0)->find();
        if (!$shop) {
            throw new \think\Exception('平台门店未绑定');
        }
        $storeId = (int)$shop['store_id'];
        $now = time();
        Db::startTrans();
        try {
            $orderNo = $this->order->create([
                'store_id'   => $storeId,
                'order_type' => 'delivery',
                'source'     => 'platform:' . $platform,
                'uid'        => 0,
                'items'      => $this->mapItems($storeId, (array)$data['items']),
                'contact'    => ['remark' => $data['remark'], 'platform_order_id' => $platformOrderId],
            ]);
            Db::name('catering_platform_order')->insert([
                'store_id'        => $storeId,
                'platform'        => $platform,
                'platform_order_id' => $platformOrderId,
                'order_no'        => $orderNo,
                'platform_status' => (string)($raw['status'] ?? 'new'),
                'accept_state'    => 'pending',
                'auto_decision'   => '',
                'deliver_type'    => (string)$data['deliver_type'],
                'platform_fee'    => (string)$data['platform_fee'],
                'raw'             => json_encode($raw, JSON_UNESCAPED_UNICODE),
                'add_time'        => $now,
                'update_time'     => $now,
            ]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }

        // 自动接单策略（营业时间与产能上限；估清在下单时已拦截）
        if ((int)$shop['auto_accept'] === 1 && (string)$shop['status'] === 'enabled') {
            $withinCapacity = $this->withinCapacity($storeId, (int)$shop['capacity_per_hour']);
            if ($withinCapacity) {
                $this->accept($orderNo, 0, true);
                Db::name('catering_platform_order')->where('platform', $platform)
                    ->where('platform_order_id', $platformOrderId)->update([
                        'auto_decision' => 'accepted', 'update_time' => time(),
                    ]);
            } else {
                $this->announce->enqueue('print_alert', '外卖产能超限，待人工接单', $orderNo, $storeId);
            }
        } else {
            $this->announce->enqueue('new_delivery', '外卖新订单，待接单', $orderNo, $storeId);
        }
        return $orderNo;
    }

    public function accept(string $orderNo, int $operatorId, bool $auto = false): void
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->find();
        if (!$order) {
            throw new \think\Exception('订单不存在');
        }
        $this->order->accept($orderNo, $operatorId, $auto);
        $platformOrder = Db::name('catering_platform_order')->where('order_no', $orderNo)->find();
        if ($platformOrder) {
            Db::name('catering_platform_order')->where('id', (int)$platformOrder['id'])->update([
                'accept_state' => $auto ? 'auto_accepted' : 'manual_accepted', 'update_time' => time(),
            ]);
            $this->adapter->replyOrder((string)$platformOrder['platform'], (string)$platformOrder['platform_order_id'], 'accept');
        }
    }

    public function reject(string $orderNo, string $reason, int $operatorId): void
    {
        $this->order->reject($orderNo, $reason, $operatorId);
        $platformOrder = Db::name('catering_platform_order')->where('order_no', $orderNo)->find();
        if ($platformOrder) {
            Db::name('catering_platform_order')->where('id', (int)$platformOrder['id'])->update([
                'accept_state' => 'rejected', 'update_time' => time(),
            ]);
            $this->adapter->replyOrder((string)$platformOrder['platform'], (string)$platformOrder['platform_order_id'], 'reject', $reason);
        }
    }

    /** 出餐回传 */
    public function ready(string $orderNo): void
    {
        $this->order->ready($orderNo);
        $platformOrder = Db::name('catering_platform_order')->where('order_no', $orderNo)->find();
        if ($platformOrder) {
            $this->adapter->replyOrder((string)$platformOrder['platform'], (string)$platformOrder['platform_order_id'], 'ready');
        }
    }

    /** 平台侧取消 */
    public function platformCancel(string $platform, string $platformOrderId, string $reason = ''): void
    {
        $row = Db::name('catering_platform_order')
            ->where('platform', $platform)->where('platform_order_id', $platformOrderId)->find();
        if (!$row || (string)$row['order_no'] === '') {
            return;
        }
        Db::name('catering_platform_order')->where('id', (int)$row['id'])->update([
            'accept_state' => 'canceled', 'platform_status' => 'canceled', 'update_time' => time(),
        ]);
        try {
            $this->order->cancel((string)$row['order_no'], $reason ?: '平台取消');
        } catch (\Throwable $e) {
            // 已收款订单走退款，由人工处理
            $this->announce->enqueue('print_alert', '平台取消订单已有收款，请退款', (string)$row['order_no'], (int)$row['store_id']);
        }
        $this->event->emit((int)$row['store_id'], 'order.updated', ['order_no' => (string)$row['order_no'], 'action' => 'platform_cancel']);
    }

    /** 轮询补漏：拉取平台新单（推单兜底，方案 5.8） */
    /** 超时未接单告警（方案 5.8）：推单未接超 N 分钟播报告警一次，只告警不自动接单 */
    public function alertOverdue(): int
    {
        $threshold = (int)sys_config('catering_accept_timeout', 5);
        $threshold = $threshold > 0 ? $threshold : 5;
        $rows = Db::name('catering_platform_order')
            ->where('accept_state', 'pending')->where('is_del', 0)
            ->where('auto_decision', '<>', 'overdue_alerted')
            ->where('add_time', '<', time() - $threshold * 60)->select()->toArray();
        foreach ($rows as $row) {
            $this->announce->enqueue('new_order', sprintf('外卖订单超时未接单（%s）', (string)$row['platform_order_id']),
                (string)($row['order_no'] ?? ''), (int)$row['store_id']);
            Db::name('catering_platform_order')->where('id', (int)$row['id'])
                ->update(['auto_decision' => 'overdue_alerted', 'update_time' => time()]);
        }
        return count($rows);
    }

    public function pollShops(): array
    {
        $shops = Db::name('catering_platform_shop')
            ->where('channel', 'delivery')->where('auth_status', 'authorized')
            ->where('status', 'enabled')->where('is_del', 0)->select()->toArray();
        $result = ['shops' => count($shops), 'ingested' => 0];
        // 各平台主动拉单接口不同，由 PlatformAdapter 接入官方文档后逐个补 pullOrders()
        return $result;
    }

    private function withinCapacity(int $storeId, int $capacityPerHour): bool
    {
        if ($capacityPerHour <= 0) {
            return true;
        }
        $count = (int)Db::name('catering_platform_order')->where('store_id', $storeId)
            ->where('add_time', '>=', time() - 3600)
            ->where('accept_state', 'in', ['auto_accepted', 'manual_accepted'])->count();
        return $count < $capacityPerHour;
    }

    /** 平台菜品 → 本侧 SKU：按商品映射表转换 */
    private function mapItems(int $storeId, array $platformItems): array
    {
        $result = [];
        foreach ($platformItems as $item) {
            $goodsId = (string)($item['goods_id'] ?? $item['sku_id'] ?? '');
            $map = Db::name('catering_platform_product')
                ->where('platform_goods_id', $goodsId)->where('is_del', 0)->find();
            if (!$map) {
                throw new \think\Exception('平台商品未映射: ' . $goodsId);
            }
            $result[] = [
                'product_id' => (int)$map['product_id'],
                'sku_unique' => (string)$map['sku_unique'],
                'num'        => (int)($item['num'] ?? 1),
                'options'    => (array)($item['options'] ?? []),
                'note'       => (string)($item['note'] ?? ''),
            ];
        }
        return $result;
    }
}
