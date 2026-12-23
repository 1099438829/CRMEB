<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 事件与流水号服务
 * 门店内 seq 在写事务内分配（方案 5.6）；流水号按营业日分段
 */
class EventService
{
    /**
     * 原子取号（catering_sequence：store_id + name 定位，business_date=0 为全局号段）
     */
    public function nextValue(int $storeId, string $name, int $step = 1): int
    {
        for ($i = 0; $i < 3; $i++) {
            $affected = Db::name('catering_sequence')
                ->where('store_id', $storeId)
                ->where('name', $name)
                ->where('business_date', 0)
                ->inc('current_value', $step)
                ->update();
            if ($affected > 0) {
                return (int)Db::name('catering_sequence')
                    ->where('store_id', $storeId)->where('name', $name)->where('business_date', 0)
                    ->value('current_value');
            }
            try {
                Db::name('catering_sequence')->insert([
                    'store_id' => $storeId, 'name' => $name, 'business_date' => 0,
                    'current_value' => 0, 'add_time' => time(), 'update_time' => time(),
                ]);
            } catch (\Throwable $e) {
                // 并发插入冲突则重试累加
            }
        }
        throw new \think\Exception('流水号获取失败，请重试');
    }

    public function nextOrderNo(int $storeId): string
    {
        return 'CD' . date('ymd') . sprintf('%05d', $this->nextValue($storeId, 'order_no'));
    }

    public function nextPaymentNo(int $storeId): string
    {
        return 'CP' . date('ymd') . sprintf('%04d', $this->nextValue($storeId, 'payment_no'));
    }

    public function nextRefundNo(int $storeId): string
    {
        return 'RF' . date('ymd') . sprintf('%04d', $this->nextValue($storeId, 'refund_no'));
    }

    public function nextPickupNo(int $storeId): string
    {
        return sprintf('%03d', $this->nextValue($storeId, 'pickup_no') % 1000);
    }

    /**
     * 事件落库（推送只是通知，数据以接口为准；WS 桥接由网关侧消费事件表）
     */
    public function emit(int $storeId, string $type, array $payload): void
    {
        $seq = $this->nextValue($storeId, 'event_seq');
        Db::name('catering_event')->insert([
            'store_id'   => $storeId,
            'seq'        => $seq,
            'event_type' => $type,
            'payload'    => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'add_time'   => time(),
        ]);
    }

    /**
     * 断线补拉（方案 5.6：GET /events?after_seq=）
     */
    public function listAfter(int $storeId, int $afterSeq, int $limit = 100): array
    {
        return Db::name('catering_event')
            ->where('store_id', $storeId)
            ->where('seq', '>', $afterSeq)
            ->order('seq', 'asc')
            ->limit($limit)
            ->select()
            ->toArray();
    }
}
