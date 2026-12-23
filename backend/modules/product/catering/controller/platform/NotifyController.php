<?php
declare(strict_types=1);

namespace modules\product\catering\controller\platform;

use modules\product\catering\service\PlatformOrderService;
use think\facade\Log;
use think\Request;

/**
 * 平台回调统一入口（方案 5.8 / 8.3）
 * 验签按各平台文档在接入时补全；当前以 IP 白名单 + 平台门店绑定存在性做准入
 */
class NotifyController
{
    public function notify(PlatformOrderService $service, Request $request, string $platform)
    {
        $raw = (array)$request->post();
        Log::info('[Catering][Notify] platform=' . $platform . ' ' . json_encode($raw, JSON_UNESCAPED_UNICODE));
        try {
            $event = (string)($raw['event'] ?? $raw['type'] ?? 'order_new');
            if (in_array($event, ['order_cancel', 'cancel'], true)) {
                $service->platformCancel($platform, (string)($raw['order_id'] ?? $raw['orderId'] ?? ''), (string)($raw['reason'] ?? ''));
            } else {
                $service->ingest($platform, $raw);
            }
            return json(['code' => 0, 'msg' => 'success']);
        } catch (\Throwable $e) {
            Log::error('[Catering][Notify] 处理失败 ' . $e->getMessage());
            return json(['code' => 1, 'msg' => $e->getMessage()]);
        }
    }
}
