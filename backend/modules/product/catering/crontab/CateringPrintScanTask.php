<?php
declare(strict_types=1);

namespace modules\product\catering\crontab;

use crmeb\crontab\CrontabTaskInterface;
use modules\product\catering\service\PrintService;
use think\facade\Log;

/** 打印任务兜底扫描（mark=cateringPrintScan，建议 5 秒级） */
class CateringPrintScanTask implements CrontabTaskInterface
{
    public function getMark(): string { return 'cateringPrintScan'; }
    public function getName(): string { return '餐饮打印任务扫描'; }
    public function getDescription(): string { return '失败退避重试、租约过期转 uncertain 并告警（方案 7.3）'; }

    public function handle(): void
    {
        try {
            $result = app(PrintService::class)->scanRetry();
            if ($result['retried'] > 0 || $result['expired'] > 0) {
                Log::info('[Catering][Print] 扫描 ' . json_encode($result));
            }
        } catch (\Throwable $e) {
            Log::error('[Catering][Print] 扫描失败 ' . $e->getMessage());
        }
    }
}
