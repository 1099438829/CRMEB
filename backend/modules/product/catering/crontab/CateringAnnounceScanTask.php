<?php
declare(strict_types=1);

namespace modules\product\catering\crontab;

use crmeb\crontab\CrontabTaskInterface;
use modules\product\catering\service\AnnounceService;
use think\facade\Log;

/** 播报任务分发（mark=cateringAnnounceScan，建议 5 秒级） */
class CateringAnnounceScanTask implements CrontabTaskInterface
{
    public function getMark(): string { return 'cateringAnnounceScan'; }
    public function getName(): string { return '餐饮播报任务分发'; }
    public function getDescription(): string { return '待播报转可拉取，失败重试（方案 6.7）'; }

    public function handle(): void
    {
        try {
            app(AnnounceService::class)->scanDispatch();
        } catch (\Throwable $e) {
            Log::error('[Catering][Announce] 分发失败 ' . $e->getMessage());
        }
    }
}
