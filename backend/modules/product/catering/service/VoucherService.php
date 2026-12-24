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
     * 确认核销（方案 3.10）：幂等键 (platform, voucher_code)
     * @param array $planItems 套餐券券内菜 [['product_id','sku_unique','num']]，核销后以 0 元行入单
     */
    public function redeem(int $storeId, string $platform, string $code, string $orderNo, int $operatorId, string $faceValue = '0.00', string $title = '', array $planItems = []): array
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
        // 套餐券券内菜：0 元行入单，顾客加点菜品照常收款（方案 3.10）
        if ($orderNo !== '' && $planItems) {
            foreach ($planItems as $pi) {
                $sku = Db::name('pt_normal_sku')->where('product_id', (int)$pi['product_id'])
                    ->where('unique_code', (string)$pi['sku_unique'])->find();
                $product = Db::name('product_center')->where('id', (int)$pi['product_id'])->find();
                if (!$sku || !$product) {
                    continue;
                }
                Db::name('order_item')->insert([
                    'order_no' => $orderNo, 'product_id' => (int)$pi['product_id'], 'product_type' => 'normal',
                    'cart_num' => (int)($pi['num'] ?? 1), 'price' => '0.00', 'total_price' => '0.00',
                    'snapshot' => json_encode(['product_name' => (string)$product['store_name'], 'voucher_line' => true, 'voucher_title' => $title], JSON_UNESCAPED_UNICODE),
                    'add_time' => $now,
                ]);
                $itemId = (int)Db::name('order_item')->where('order_no', $orderNo)->order('id', 'desc')->value('id');
                Db::name('catering_order_item')->insert([
                    'item_id' => $itemId, 'order_no' => $orderNo, 'store_id' => $storeId, 'round_no' => 1,
                    'sku_unique' => (string)$pi['sku_unique'], 'station_code' => '', 'kitchen_status' => 'pending',
                    'voided_num' => 0, 'options' => '[]', 'note' => '团购券核销', 'add_source' => 'voucher',
                    'operator_id' => $operatorId, 'add_time' => $now, 'update_time' => $now,
                ]);
            }
        }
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
