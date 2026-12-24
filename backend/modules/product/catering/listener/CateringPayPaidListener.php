<?php
declare(strict_types=1);

namespace modules\product\catering\listener;

use modules\product\catering\service\PaymentService;
use think\facade\Log;

/**
 * 餐饮收款分笔支付成功异步回调（方案 C3）
 * NotifyListener → PayNotifyServices::paid → event('CateringPayPaid')
 */
class CateringPayPaidListener
{
    public function handle($event): void
    {
        [$paymentNo, $tradeNo, $channel] = $event;
        try {
            app(PaymentService::class)->scanPaid((string)$paymentNo, (string)$tradeNo, (string)$channel);
        } catch (\Throwable $e) {
            Log::error('[Catering] 分笔支付回调处理失败 payment_no=' . $paymentNo . ' ' . $e->getMessage());
        }
    }
}
