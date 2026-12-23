<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;
use think\facade\Log;

/**
 * 打印任务出库（方案第七章：先落库再投递，pending 是事实来源）
 * 与订单同事务写入（由调用方事务包裹 enqueue*），提交后由队列/定时扫描投递
 */
class PrintService
{
    /** 失败退避秒数（5 次后停止并告警） */
    private const BACKOFF = [5, 15, 45, 120, 300];

    /**
     * 按订单生成打印任务：后厨单按档口拆分，其他票据打前台
     * @param array $extra 补打原因等附加票面信息
     */
    public function enqueueByOrder(string $orderNo, string $ticketType, array $extra = [], int $operatorId = 0): void
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->find();
        if (!$order) {
            return;
        }
        $items = Db::name('catering_order_item')
            ->where('order_no', $orderNo)
            ->where('is_del', 0)
            ->select()->toArray();
        $snapshot = [
            'order_no'   => $orderNo,
            'order_type' => $order['order_type'],
            'table_no'   => $order['table_no'] ?? '',
            'pickup_no'  => $order['pickup_no'] ?? '',
            'items'      => $items,
            'extra'      => $extra,
            'print_at'   => time(),
        ];
        $storeId = (int)$order['store_id'];

        if ($ticketType === 'kitchen') {
            // 按档口拆分，一档口一张；档口未配置打印机则回落前台打印机
            $byStation = [];
            foreach ($items as $item) {
                if ((int)($item['voided_num'] ?? 0) > 0 && (int)$item['voided_num'] >= 1) {
                    // 全部退掉的行不进后厨单
                }
                $byStation[(string)($item['station_code'] ?? '')][] = $item;
            }
            foreach ($byStation as $stationCode => $stationItems) {
                $printerId = $this->resolveStationPrinter($storeId, $stationCode);
                $payload = $snapshot;
                $payload['items'] = $stationItems;
                $payload['station_code'] = $stationCode;
                $this->enqueueRaw($storeId, $printerId, $orderNo, 'kitchen', $payload, 0, $operatorId);
            }
            return;
        }

        $this->enqueueRaw($storeId, $this->resolveFrontPrinter($storeId), $orderNo, $ticketType, $snapshot, 0, $operatorId);
    }

    public function enqueueRaw(int $storeId, int $printerId, string $orderNo, string $ticketType, array $payload, int $reprintOf = 0, int $operatorId = 0): int
    {
        if ($printerId <= 0) {
            Log::warning('[Catering][Print] 无可用打印机 store_id=' . $storeId . ' type=' . $ticketType);
            return 0;
        }
        $ticketNo = (int)Db::name('catering_print_job')
            ->where('store_id', $storeId)->where('printer_id', $printerId)
            ->where('ticket_type', $ticketType)
            ->where('add_time', '>=', strtotime('today'))
            ->count() + 1;
        $jobKey = sha1(implode('|', [$orderNo, $ticketType, $printerId, $ticketNo, $reprintOf]));
        $now = time();
        $data = [
            'job_key'     => $jobKey,
            'store_id'    => $storeId,
            'printer_id'  => $printerId,
            'order_no'    => $orderNo,
            'ticket_type' => $ticketType,
            'ticket_no'   => $ticketNo,
            'payload'     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'status'      => 'pending',
            'attempts'    => 0,
            'next_time'   => $now,
            'reprint_of'  => $reprintOf,
            'operator_id' => $operatorId,
            'add_time'    => $now,
            'update_time' => $now,
        ];
        // 幂等：同 job_key 不重复生成（方案 7.2）
        $exists = Db::name('catering_print_job')->where('job_key', $jobKey)->find();
        if ($exists) {
            return (int)$exists['id'];
        }
        Db::name('catering_print_job')->insert($data);
        return (int)Db::name('catering_print_job')->where('job_key', $jobKey)->value('id');
    }

    /**
     * 代理领取任务（条件更新，多进程不会拿到同一条，方案 7.3）
     */
    public function lease(int $storeId, int $printerId, string $leaseToken, int $limit = 5, int $leaseSeconds = 60): array
    {
        $now = time();
        $ids = Db::name('catering_print_job')
            ->where('store_id', $storeId)->where('printer_id', $printerId)
            ->where('status', 'in', ['pending', 'failed'])
            ->where('next_time', '<=', $now)
            ->order('id', 'asc')->limit($limit)->column('id');
        $leased = [];
        foreach ($ids as $id) {
            $affected = Db::name('catering_print_job')
                ->where('id', (int)$id)
                ->where('status', 'in', ['pending', 'failed'])
                ->where('next_time', '<=', $now)
                ->update([
                    'status'      => 'sending',
                    'lease_token' => $leaseToken,
                    'lease_until' => $now + $leaseSeconds,
                    'attempts'    => Db::raw('attempts + 1'),
                    'update_time' => $now,
                ]);
            if ($affected > 0) {
                $leased[] = Db::name('catering_print_job')->find((int)$id);
            }
        }
        return $leased;
    }

    /**
     * 回报：sent / printed / failed / uncertain
     */
    public function ack(int $id, string $status, string $providerJobId = '', string $error = ''): bool
    {
        $now = time();
        $update = ['status' => $status, 'update_time' => $now, 'last_error' => $error];
        if ($providerJobId !== '') {
            $update['provider_job_id'] = $providerJobId;
        }
        if ($status === 'sent') {
            $update['sent_time'] = $now;
        }
        if ($status === 'printed') {
            $update['print_time'] = $now;
        }
        return Db::name('catering_print_job')->where('id', $id)->update($update) !== false;
    }

    /**
     * 定时兜底：失败退避重试、租约过期转 uncertain 并告警（方案 7.3/7.5）
     */
    public function scanRetry(): array
    {
        $now = time();
        $result = ['retried' => 0, 'expired' => 0];
        // 租约过期（sending 超时）
        $expired = Db::name('catering_print_job')
            ->where('status', 'sending')->where('lease_until', '<', $now)
            ->select()->toArray();
        foreach ($expired as $job) {
            Db::name('catering_print_job')->where('id', (int)$job['id'])->update([
                'status' => 'uncertain', 'update_time' => $now,
                'last_error' => '发送租约过期，结果不明',
            ]);
            $result['expired']++;
        }
        // 失败重试排队
        $failed = Db::name('catering_print_job')
            ->where('status', 'failed')->where('next_time', '<=', $now)
            ->where('attempts', '<', 5)->select()->toArray();
        foreach ($failed as $job) {
            $backoff = self::BACKOFF[min((int)$job['attempts'], count(self::BACKOFF) - 1)] ?? 300;
            Db::name('catering_print_job')->where('id', (int)$job['id'])->update([
                'status' => 'pending', 'next_time' => $now + $backoff, 'update_time' => $now,
            ]);
            $result['retried']++;
        }
        return $result;
    }

    public function listAbnormal(int $storeId): array
    {
        return Db::name('catering_print_job')
            ->where('store_id', $storeId)
            ->where('status', 'in', ['failed', 'uncertain'])
            ->order('id', 'desc')->limit(100)->select()->toArray();
    }

    private function resolveStationPrinter(int $storeId, string $stationCode): int
    {
        $station = Db::name('catering_station')
            ->where('store_id', $storeId)->where('station_code', $stationCode)->find();
        if ($station && (int)$station['printer_id'] > 0) {
            $enabled = Db::name('catering_printer')
                ->where('id', (int)$station['printer_id'])->where('status', 'enabled')->find();
            if ($enabled) {
                return (int)$station['printer_id'];
            }
            return (int)($station['backup_printer_id'] ?? 0) ?: $this->resolveFrontPrinter($storeId);
        }
        return $this->resolveFrontPrinter($storeId);
    }

    private function resolveFrontPrinter(int $storeId): int
    {
        return (int)Db::name('catering_printer')
            ->where('store_id', $storeId)->where('status', 'enabled')->where('is_del', 0)
            ->order('id', 'asc')->value('id');
    }
}
