<?php
declare(strict_types=1);

namespace modules\product\catering\crontab;

use crmeb\crontab\CrontabTaskInterface;
use modules\product\catering\service\PaymentService;
use modules\product\catering\service\PlatformOrderService;
use think\facade\Log;

/** 平台推单补漏与付款码分笔补偿（mark=cateringPlatformPoll，建议 30 秒级） */
class CateringPlatformPollTask implements CrontabTaskInterface
{
    public function getMark(): string { return 'cateringPlatformPoll'; }
    public function getName(): string { return '餐饮平台轮询与收款补偿'; }
    public function getDescription(): string { return '外卖推单轮询补漏、付款码超时转 unknown 并告警（方案 3.6/5.8）'; }

    public function handle(): void
    {
        try {
            $service = app(PlatformOrderService::class);
            $service->pollShops();
            $service->alertOverdue();
            app(PaymentService::class)->compensateScan();
        } catch (\Throwable $e) {
            Log::error('[Catering][Platform] 轮询失败 ' . $e->getMessage());
        }
    }
}
