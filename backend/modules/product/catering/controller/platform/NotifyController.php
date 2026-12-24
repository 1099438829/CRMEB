<?php
declare(strict_types=1);

namespace modules\product\catering\controller\platform;

use modules\product\catering\service\PlatformAdapter;
use modules\product\catering\service\PlatformOrderService;
use think\facade\Log;
use think\Request;

/**
 * 平台回调统一入口（方案 5.8 / 8.3）
 * 防护链：时间窗 ±5 分钟 → nonce 防重放 → 平台算法验签（fail-closed）
 * 各平台报文字段名以官方文档为准，接入时在 normalizeOrder/verifyNotify 内补映射
 */
class NotifyController
{
    public function notify(PlatformOrderService $service, PlatformAdapter $adapter, Request $request, string $platform)
    {
        $raw = (array)$request->post();
        Log::info('[Catering][Notify] platform=' . $platform . ' ' . json_encode($raw, JSON_UNESCAPED_UNICODE));

        // 时间窗（防重放第一道）
        $ts = (int)($raw['timestamp'] ?? 0);
        if ($ts > 0 && abs(time() - $ts) > 300) {
            return json(['code' => 1, 'msg' => 'timestamp expired']);
        }
        // nonce 一次性（防重放第二道）
        $nonce = (string)($raw['nonce'] ?? '');
        if ($nonce !== '') {
            $replayKey = 'catering_notify_' . md5($platform . '|' . $nonce);
            if (cache($replayKey)) {
                return json(['code' => 1, 'msg' => 'duplicate notify']);
            }
            cache($replayKey, 1, 600);
        }
        // 验签：密钥取门店授权配置，未配置密钥拒绝（fail-closed）
        $storeId = (int)($raw['store_id'] ?? 0);
        if (!$adapter->verifyNotify($platform, $storeId, $raw)) {
            Log::warning('[Catering][Notify] 验签失败 platform=' . $platform . ' store=' . $storeId);
            return json(['code' => 1, 'msg' => 'invalid sign']);
        }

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
