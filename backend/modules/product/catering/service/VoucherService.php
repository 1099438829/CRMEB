<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 团购券核销（方案 3.10 / 5.9）：查券 → 核销 → 冲正 → 结算
 * 幂等键 (platform, voucher_code) 唯一；结果不明先查再定，不重复核销
 */
class VoucherService
{
    public function __construct(private PlatformAdapter $adapter)
    {
    }

    /** 查券 */
    public function query(string $platform, string $code): array
    {
        if (!$this->adapter->isGroupbuy($platform)) {
            throw new \think\Exception('平台不支持团购核销');
        }
        $info = $this->adapter->queryVoucher($platform, $code);
        if (!$info) {
            throw new \think\Exception('券无效、过期或已使用');
        }
        return $info;
    }

    /**
     * 确认核销
     * @param int $voucherId 查询回执中的券信息直接核销；挂单可传 order_no
     */
    public function redeem(int $storeId, string $platform, string $code, string $orderNo, int $operatorId, string $faceValue = '0.00', string $title = ''): array
    {
        $dup = Db::name('catering_voucher_redeem')
            ->where('platform', $platform)->where('voucher_code', $code)->where('is_del', 0)->find();
        if ($dup) {
            throw new \think\Exception('该券已核销');
        }
        $now = time();
        $ok = $this->adapter->redeemVoucher($platform, $code, $orderNo);
        if (!$ok) {
            throw new \think\Exception('平台核销未确认，请稍后查券确认状态');
        }
        Db::name('catering_voucher_redeem')->insert([
            'store_id'     => $storeId,
            'platform'     => $platform,
            'voucher_code' => $code,
            'voucher_title' => $title,
            'face_value'   => $faceValue,
            'deduct_value' => $faceValue,
            'order_no'     => $orderNo,
            'state'        => 'redeemed',
            'operator_id'  => $operatorId,
            'raw'          => json_encode(['redeem_time' => $now], JSON_UNESCAPED_UNICODE),
            'add_time'     => $now,
            'update_time'  => $now,
        ]);
        return ['platform' => $platform, 'voucher_code' => $code, 'face_value' => $faceValue];
    }

    /** 当日冲正（平台支持时） */
    public function reverse(int $storeId, int $id, int $operatorId): void
    {
        $row = Db::name('catering_voucher_redeem')->where('id', $id)
            ->where('store_id', $storeId)->where('is_del', 0)->find();
        if (!$row) {
            throw new \think\Exception('核销记录不存在');
        }
        if ((string)$row['state'] !== 'redeemed') {
            throw new \think\Exception('当前状态不能冲正');
        }
        if ((int)$row['add_time'] < strtotime('today')) {
            throw new \think\Exception('仅支持当日冲正，跨日请走平台争议流程');
        }
        if (!$this->adapter->reverseVoucher((string)$row['platform'], (string)$row['voucher_code'])) {
            throw new \think\Exception('平台冲正未确认');
        }
        Db::name('catering_voucher_redeem')->where('id', $id)->update([
            'state' => 'reversed', 'update_time' => time(),
        ]);
    }

    public function lists(int $storeId, int $page = 1, int $limit = 20): array
    {
        $q = Db::name('catering_voucher_redeem')->where('store_id', $storeId)->where('is_del', 0);
        return ['list' => $q->order('id', 'desc')->page($page, $limit)->select()->toArray(), 'count' => (clone $q)->count()];
    }

    /** 结算标记（账单比对后由任务写入） */
    public function markSettled(int $id, int $settleTime): void
    {
        Db::name('catering_voucher_redeem')->where('id', $id)->update([
            'state' => 'settled', 'settle_time' => $settleTime, 'update_time' => time(),
        ]);
    }
}
