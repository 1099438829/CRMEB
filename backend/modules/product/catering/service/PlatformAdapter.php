<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;
use think\facade\Http;
use think\facade\Log;

/**
 * 外卖/团购平台统一适配器（方案 4.1 platform/）
 * 六平台共用一套模板方法，差异收敛在 PLATFORMS 配置与报文映射；
 * 接口能力、配额以各平台官方文档为准，接入时按文档补全签名与报文字段
 */
class PlatformAdapter
{
    /** 平台配置：类型（delivery/groupbuy）、接口根地址、签名方式 */
    private const PLATFORMS = [
        'meituan'       => ['type' => 'delivery', 'base' => 'https://openapi.meituan.com', 'sign' => 'sha256'],
        'taobao_flash'  => ['type' => 'delivery', 'base' => 'https://eco.taobao.com/router/rest', 'sign' => 'md5'],
        'jd_now'        => ['type' => 'delivery', 'base' => 'https://api.jddj.com', 'sign' => 'md5'],
        'douyin'        => ['type' => 'groupbuy', 'base' => 'https://open.douyin.com', 'sign' => 'sha256'],
        'taobao'        => ['type' => 'groupbuy', 'base' => 'https://eco.taobao.com/router/rest', 'sign' => 'md5'],
        'dianping'      => ['type' => 'groupbuy', 'base' => 'https://openapi.dianping.com', 'sign' => 'sha256'],
    ];

    public function isDelivery(string $platform): bool
    {
        return (self::PLATFORMS[$platform]['type'] ?? '') === 'delivery';
    }

    public function isGroupbuy(string $platform): bool
    {
        return (self::PLATFORMS[$platform]['type'] ?? '') === 'groupbuy';
    }

    /**
     * 解析推单报文为标准结构
     * @return array {platform_order_id, shop_id, items[], total, remark, deliver_type, raw}
     */
    public function normalizeOrder(string $platform, array $raw): array
    {
        // 各平台字段映射在接入时按官方文档补全；此处给出标准结构骨架
        return [
            'platform'          => $platform,
            'platform_order_id' => (string)($raw['order_id'] ?? $raw['orderId'] ?? ''),
            'shop_id'           => (string)($raw['shop_id'] ?? $raw['storeId'] ?? ''),
            'items'             => (array)($raw['items'] ?? []),
            'total'             => (string)($raw['total'] ?? '0.00'),
            'platform_fee'      => (string)($raw['fee'] ?? '0.00'),
            'remark'            => (string)($raw['remark'] ?? ''),
            'deliver_type'      => (string)($raw['deliver_type'] ?? 'platform'),
            'raw'               => $raw,
        ];
    }

    /** 回传订单状态（accept/reject/ready/finished/canceled），幂等 */
    public function replyOrder(string $platform, string $platformOrderId, string $action, string $reason = ''): bool
    {
        return $this->request($platform, 'order/' . $action, [
            'order_id' => $platformOrderId,
            'reason'   => $reason,
        ]);
    }

    /** 库存价格推送（估清同步） */
    public function pushStock(string $platform, int $storeId, array $item): bool
    {
        return $this->request($platform, 'product/stock', $item);
    }

    /** 团购券查询 */
    public function queryVoucher(string $platform, string $code): ?array
    {
        $resp = $this->requestRaw($platform, 'voucher/query', ['code' => $code]);
        if (!$resp || empty($resp['valid'])) {
            return null;
        }
        return [
            'platform'    => $platform,
            'voucher_code' => $code,
            'title'       => (string)($resp['title'] ?? ''),
            'face_value'  => (string)($resp['face_value'] ?? '0.00'),
            'scope'       => (array)($resp['scope'] ?? []),
        ];
    }

    /** 团购券核销 */
    public function redeemVoucher(string $platform, string $code, string $orderNo = ''): bool
    {
        return $this->request($platform, 'voucher/redeem', ['code' => $code, 'order_no' => $orderNo]);
    }

    /** 团购券冲正（当日误核销） */
    public function reverseVoucher(string $platform, string $code): bool
    {
        return $this->request($platform, 'voucher/reverse', ['code' => $code]);
    }

    private function request(string $platform, string $path, array $params): bool
    {
        $resp = $this->requestRaw($platform, $path, $params);
        return is_array($resp) && (($resp['success'] ?? false) === true || ($resp['code'] ?? '') === '0');
    }

    /**
     * 平台请求：签名与报文按平台配置生成；失败只记日志并返回空（由调用方决定重试/告警）
     */
    private function requestRaw(string $platform, string $path, array $params): ?array
    {
        $conf = self::PLATFORMS[$platform] ?? null;
        if (!$conf) {
            Log::error('[Catering][Platform] 未知平台: ' . $platform);
            return null;
        }
        $auth = Db::name('catering_platform_shop')->where('platform', $platform)
            ->where('auth_status', 'authorized')->where('is_del', 0)->find();
        $authInfo = is_array($auth) ? (json_decode((string)$auth['auth_info'], true) ?: []) : [];
        $payload = array_merge($params, [
            'platform'  => $platform,
            'timestamp' => time(),
            'nonce'     => md5(uniqid((string)mt_rand(), true)),
            'auth'      => $authInfo,
        ]);
        $payload['sign'] = $this->signPayload($platform, (string)($authInfo['app_secret'] ?? $authInfo['secret'] ?? ''), $payload);
        try {
            $resp = Http::timeout(10)->post(rtrim($conf['base'], '/') . '/' . ltrim($path, '/'), $payload);
            if (!$resp->isOk()) {
                Log::warning('[Catering][Platform] 请求失败 ' . $platform . '/' . $path . ' http=' . $resp->getCode());
                return null;
            }
            return (array)$resp->json();
        } catch (\Throwable $e) {
            Log::warning('[Catering][Platform] 请求异常 ' . $platform . '/' . $path . ' ' . $e->getMessage());
            return null;
        }
    }

    /** 报文签名：按平台配置算法（sha256=HMAC-SHA256，md5=拼接摘要），密钥取授权配置 */
    private function signPayload(string $platform, string $secret, array $params): string
    {
        unset($params['sign'], $params['auth']);
        ksort($params);
        $base = implode('&', array_map(
            fn($k, $v) => $k . '=' . (is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE)),
            array_keys($params),
            array_values($params)
        ));
        $algo = self::PLATFORMS[$platform]['sign'] ?? 'md5';
        return $algo === 'sha256' ? hash_hmac('sha256', $base, $secret) : md5($base . '&' . $secret);
    }

    /**
     * 平台回调验签（方案 3.9）：密钥取该门店授权配置 auth_info；
     * 未配置密钥或签名不符一律拒绝（fail-closed），不静默放行
     */
    public function verifyNotify(string $platform, int $storeId, array $params): bool
    {
        if (!isset(self::PLATFORMS[$platform])) {
            return false;
        }
        $shop = Db::name('catering_platform_shop')
            ->where('store_id', $storeId)->where('platform', $platform)->where('is_del', 0)->find();
        if (!$shop) {
            return false;
        }
        $authInfo = is_string($shop['auth_info']) ? (json_decode((string)$shop['auth_info'], true) ?: []) : (array)$shop['auth_info'];
        $secret = (string)($authInfo['app_secret'] ?? $authInfo['secret'] ?? '');
        $sign = (string)($params['sign'] ?? '');
        if ($secret === '' || $sign === '') {
            return false;
        }
        return hash_equals($this->signPayload($platform, $secret, $params), $sign);
    }
}
