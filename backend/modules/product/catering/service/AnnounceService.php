<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 播报服务（方案 6.7）：收款/外卖新单/打印告警播报
 * 任务先落库再分发；云喇叭拉取或厂商协议推送，POS 端 TTS 兜底
 */
class AnnounceService
{
    /**
     * 入队播报（幂等：同 ref_no + type 两分钟内不重复播）
     */
    public function enqueue(string $type, string $content, string $refNo, int $storeId = 0): void
    {
        if ($storeId <= 0 && $refNo !== '') {
            $storeId = (int)Db::name('catering_order')->where('order_no', $refNo)->value('store_id');
        }
        if ($storeId <= 0) {
            return;
        }
        $dup = Db::name('catering_announce')
            ->where('store_id', $storeId)->where('type', $type)->where('ref_no', $refNo)
            ->where('add_time', '>=', time() - 120)->where('state', 'in', ['pending', 'sent', 'played'])
            ->find();
        if ($dup) {
            return;
        }
        $now = time();
        Db::name('catering_announce')->insert([
            'store_id'   => $storeId,
            'type'       => $type,
            'content'    => mb_substr($content, 0, 250),
            'ref_no'     => $refNo,
            'speaker_id' => 0,
            'state'      => 'pending',
            'attempts'   => 0,
            'next_time'  => $now,
            'add_time'   => $now,
            'update_time' => $now,
        ]);
    }

    /**
     * 定时扫描：pending 转 sent 供设备/POS 拉取；failed 退避重试，5 次后停止
     */
    public function scanDispatch(): array
    {
        $now = time();
        $result = ['sent' => 0, 'retried' => 0];
        $pending = Db::name('catering_announce')
            ->where('state', 'pending')->where('next_time', '<=', $now)
            ->limit(50)->select()->toArray();
        foreach ($pending as $row) {
            Db::name('catering_announce')->where('id', (int)$row['id'])
                ->update(['state' => 'sent', 'attempts' => Db::raw('attempts + 1'), 'update_time' => $now]);
            $result['sent']++;
        }
        $failed = Db::name('catering_announce')
            ->where('state', 'failed')->where('attempts', '<', 5)->where('next_time', '<=', $now)
            ->limit(50)->select()->toArray();
        foreach ($failed as $row) {
            Db::name('catering_announce')->where('id', (int)$row['id'])->update([
                'state' => 'pending', 'next_time' => $now + 15, 'update_time' => $now,
            ]);
            $result['retried']++;
        }
        return $result;
    }

    /**
     * 设备/POS 拉取待播报（云喇叭模式）
     */
    public function pull(int $storeId, int $afterId = 0, int $limit = 20): array
    {
        return Db::name('catering_announce')
            ->where('store_id', $storeId)->where('id', '>', $afterId)
            ->where('state', 'in', ['pending', 'sent'])
            ->order('id', 'asc')->limit($limit)->select()->toArray();
    }

    public function markPlayed(int $id): void
    {
        Db::name('catering_announce')->where('id', $id)
            ->update(['state' => 'played', 'update_time' => time()]);
    }

    public function markFailed(int $id): void
    {
        Db::name('catering_announce')->where('id', $id)
            ->update(['state' => 'failed', 'update_time' => time()]);
    }
}
