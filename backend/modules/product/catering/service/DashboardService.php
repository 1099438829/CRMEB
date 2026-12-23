<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 数据面板（方案 6.8）：实时查询 + 营业日小时快照聚合
 */
class DashboardService
{
    /** 实时指标 */
    public function realtime(int $storeId): array
    {
        $today = (int)date('Ymd');
        $payRows = Db::name('catering_payment')->where('store_id', $storeId)
            ->where('business_date', $today)->where('status', 'success')->where('is_del', 0)
            ->field('channel, SUM(amount) amount, COUNT(*) cnt')->group('channel')->select()->toArray();
        $channels = [];
        $total = '0.00';
        foreach ($payRows as $row) {
            $channels[(string)$row['channel']] = ['amount' => (string)$row['amount'], 'count' => (int)$row['cnt']];
            $total = bcadd($total, (string)$row['amount'], 2);
        }
        $orderCount = (int)Db::name('catering_order')->where('store_id', $storeId)
            ->where('business_date', $today)->where('is_del', 0)->count();
        $pendingDelivery = (int)Db::name('catering_platform_order')->where('store_id', $storeId)
            ->where('accept_state', 'pending')->count();
        $printAlerts = (int)Db::name('catering_print_job')->where('store_id', $storeId)
            ->where('status', 'in', ['failed', 'uncertain'])->count();
        $refund = (string)Db::name('catering_payment_refund')->where('store_id', $storeId)
            ->where('business_date', $today)->where('status', 'success')->sum('amount');
        return [
            'date'              => $today,
            'total_amount'      => $total,
            'channels'          => $channels,
            'order_count'       => $orderCount,
            'avg_amount'        => $orderCount > 0 ? bcdiv($total, (string)$orderCount, 2) : '0.00',
            'refund_amount'     => $refund,
            'pending_delivery'  => $pendingDelivery,
            'print_alerts'      => $printAlerts,
            'tables_total'      => (int)Db::name('catering_table')->where('store_id', $storeId)->where('is_del', 0)->count(),
            'tables_dining'     => (int)Db::name('catering_table')->where('store_id', $storeId)
                ->where('is_del', 0)->where('session_id', '>', 0)->count(),
        ];
    }

    /** 小时快照聚合（crontab 每小时调用；幂等 upsert） */
    public function aggregateHour(int $storeId, int $hour): void
    {
        $today = (int)date('Ymd');
        $from = strtotime(sprintf('%04d-%02d-%02d %02d:00:00', (int)substr((string)$today, 0, 4), (int)substr((string)$today, 4, 2), (int)substr((string)$today, 6, 2), $hour));
        $payRows = Db::name('catering_payment')->where('store_id', $storeId)
            ->where('add_time', '>=', $from)->where('add_time', '<', $from + 3600)
            ->where('status', 'success')->where('is_del', 0)
            ->field('channel, SUM(amount) amount, COUNT(*) cnt')->group('channel')->select()->toArray();
        $metrics = [
            'channels'     => [],
            'order_count'  => (int)Db::name('catering_order')->where('store_id', $storeId)
                ->where('add_time', '>=', $from)->where('add_time', '<', $from + 3600)->where('is_del', 0)->count(),
            'delivery_count' => (int)Db::name('catering_platform_order')->where('store_id', $storeId)
                ->where('add_time', '>=', $from)->where('add_time', '<', $from + 3600)->count(),
            'voucher_amount' => (string)Db::name('catering_voucher_redeem')->where('store_id', $storeId)
                ->where('add_time', '>=', $from)->where('add_time', '<', $from + 3600)
                ->where('state', 'in', ['redeemed', 'settled'])->sum('deduct_value'),
        ];
        foreach ($payRows as $row) {
            $metrics['channels'][(string)$row['channel']] = (string)$row['amount'];
        }
        $now = time();
        $exists = Db::name('catering_dashboard_stat')
            ->where('store_id', $storeId)->where('biz_date', (string)$today)->where('hour', $hour)->find();
        if ($exists) {
            Db::name('catering_dashboard_stat')->where('id', (int)$exists['id'])
                ->update(['metrics' => json_encode($metrics, JSON_UNESCAPED_UNICODE), 'update_time' => $now]);
        } else {
            Db::name('catering_dashboard_stat')->insert([
                'store_id' => $storeId, 'biz_date' => (string)$today, 'hour' => $hour,
                'metrics' => json_encode($metrics, JSON_UNESCAPED_UNICODE),
                'add_time' => $now, 'update_time' => $now,
            ]);
        }
    }
}
