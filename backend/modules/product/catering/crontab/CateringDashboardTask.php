<?php
declare(strict_types=1);

namespace modules\product\catering\crontab;

use crmeb\crontab\CrontabTaskInterface;
use modules\product\catering\service\DashboardService;
use think\facade\Db;
use think\facade\Log;

/** 数据面板小时聚合（mark=cateringDashboard，每小时执行） */
class CateringDashboardTask implements CrontabTaskInterface
{
    public function getMark(): string { return 'cateringDashboard'; }
    public function getName(): string { return '餐饮数据面板聚合'; }
    public function getDescription(): string { return '按门店聚合营业日小时快照（方案 4.5/6.8）'; }

    public function handle(): void
    {
        try {
            $hour = (int)date('G');
            $storeIds = Db::name('catering_store')->where('is_del', 0)->column('store_id');
            foreach ($storeIds as $storeId) {
                app(DashboardService::class)->aggregateHour((int)$storeId, $hour);
            }
        } catch (\Throwable $e) {
            Log::error('[Catering][Dashboard] 聚合失败 ' . $e->getMessage());
        }
    }
}
