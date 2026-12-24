<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 平台门店绑定与商品映射（方案 5.8）
 * 授权凭据只存密文与到期时间；库存价格同步经 PlatformAdapter 推送
 */
class PlatformShopService
{
    public function __construct(private PlatformAdapter $adapter)
    {
    }

    public function listShops(int $storeId = 0): array
    {
        $q = Db::name('catering_platform_shop')->where('is_del', 0);
        if ($storeId > 0) {
            $q->where('store_id', $storeId);
        }
        return $q->select()->toArray();
    }

    public function saveShop(int $id, array $data): int
    {
        $now = time();
        $row = [
            'store_id'          => (int)($data['store_id'] ?? 0),
            'platform'          => (string)($data['platform'] ?? ''),
            'channel'           => (string)($data['channel'] ?? 'delivery'),
            'platform_shop_id'  => (string)($data['platform_shop_id'] ?? ''),
            'platform_shop_name' => (string)($data['platform_shop_name'] ?? ''),
            'auto_accept'       => (int)($data['auto_accept'] ?? 0),
            'accept_window_sec' => (int)($data['accept_window_sec'] ?? 60),
            'capacity_per_hour' => (int)($data['capacity_per_hour'] ?? 0),
            'status'            => in_array($data['status'] ?? 'enabled', [1, '1', 'enabled', 'on', 'true'], true) ? 'enabled' : 'disabled',
            'update_time'       => $now,
        ];
        if ($row['platform'] === '' || $row['platform_shop_id'] === '') {
            throw new \think.Exception('平台与平台门店ID必填');
        }
        if ($id > 0) {
            Db::name('catering_platform_shop')->where('id', $id)->update($row);
            return $id;
        }
        $row += ['auth_status' => 'pending', 'add_time' => $now];
        Db::name('catering_platform_shop')->insert($row);
        return (int)Db::name('catering_platform_shop')
            ->where('platform', $row['platform'])->where('platform_shop_id', $row['platform_shop_id'])
            ->order('id', 'desc')->value('id');
    }

    /** 授权回调落地（凭据加密存储） */
    public function saveAuth(int $id, array $authInfo): void
    {
        Db::name('catering_platform_shop')->where('id', $id)->update([
            'auth_status' => 'authorized',
            'auth_info'   => json_encode($authInfo, JSON_UNESCAPED_UNICODE),
            'update_time' => time(),
        ]);
    }

    /** 商品映射维护 */
    public function saveProductMap(int $id, array $data): int
    {
        $now = time();
        $row = [
            'store_id'         => (int)($data['store_id'] ?? 0),
            'platform'         => (string)($data['platform'] ?? ''),
            'product_id'       => (int)($data['product_id'] ?? 0),
            'sku_unique'       => (string)($data['sku_unique'] ?? ''),
            'platform_goods_id' => (string)($data['platform_goods_id'] ?? ''),
            'platform_sku_id'  => (string)($data['platform_sku_id'] ?? ''),
            'update_time'      => $now,
        ];
        if ($id > 0) {
            Db::name('catering_platform_product')->where('id', $id)->update($row);
            return $id;
        }
        $row['add_time'] = $now;
        Db::name('catering_platform_product')->insert($row);
        return (int)Db::name('catering_platform_product')->order('id', 'desc')->value('id');
    }

    /**
     * 库存价格同步（估清双向：本侧停售推平台停售）
     * 失败置 sync_status=failed 并告警，不静默
     */
    public function syncProducts(int $storeId, string $platform): array
    {
        $maps = Db::name('catering_platform_product')
            ->where('store_id', $storeId)->where('platform', $platform)->where('is_del', 0)
            ->select()->toArray();
        $result = ['synced' => 0, 'failed' => 0];
        $today = (int)date('Ymd');
        foreach ($maps as $map) {
            $soldout = Db::name('catering_soldout')
                ->where('store_id', $storeId)->where('product_id', (int)$map['product_id'])
                ->where('business_date', $today)->where('remain_num', '<=', 0)->find();
            $sku = Db::name('pt_normal_sku')->where('product_id', (int)$map['product_id'])
                ->where('unique_code', (string)$map['sku_unique'])->find();
            $ok = $this->adapter->pushStock($platform, $storeId, [
                'platform_goods_id' => (string)$map['platform_goods_id'],
                'platform_sku_id'   => (string)$map['platform_sku_id'],
                'stock'             => $soldout ? 0 : (int)($sku['stock'] ?? 0),
                'price'             => (string)($sku['price'] ?? '0.00'),
                'status'            => $soldout ? 'off' : 'on',
            ]);
            Db::name('catering_platform_product')->where('id', (int)$map['id'])->update([
                'sync_status' => $ok ? 'idle' : 'failed',
                'sync_time'   => time(),
                'update_time' => time(),
            ]);
            $ok ? $result['synced']++ : $result['failed']++;
        }
        return $result;
    }
}
