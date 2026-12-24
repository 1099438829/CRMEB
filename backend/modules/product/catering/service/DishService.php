<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 菜品扩展、口味组、档口与估清（方案 2.7/3.x）
 * 菜品本体在商品中台（eb_product_center + eb_pt_normal_sku），这里只管餐饮属性
 */
class DishService
{
    public function saveDishExt(int $productId, array $data): int
    {
        $now = time();
        $row = [
            'product_id'       => $productId,
            'status'           => (string)($data['status'] ?? 'on'),
            'station_code'     => (string)($data['station_code'] ?? ''),
            'option_group_ids' => json_encode(array_values((array)($data['option_group_ids'] ?? []))),
            'track_stock'      => (int)($data['track_stock'] ?? 0),
            'sort'             => (int)($data['sort'] ?? 0),
            'update_time'      => $now,
        ];
        $exists = Db::name('catering_dish')->where('product_id', $productId)->find();
        if ($exists) {
            Db::name('catering_dish')->where('product_id', $productId)->update($row);
            return (int)$exists['id'];
        }
        $row['add_time'] = $now;
        Db::name('catering_dish')->insert($row);
        return (int)Db::name('catering_dish')->where('product_id', $productId)->value('id');
    }

    public function getDishExt(int $productId): ?array
    {
        $row = Db::name('catering_dish')->where('product_id', $productId)->find();
        return $row ?: null;
    }

    /** 菜单（含估清状态）：菜品主体从商品中台取，估清从 catering_soldout 取 */
    public function menu(int $storeId): array
    {
        $today = (int)date('Ymd');
        $soldout = Db::name('catering_soldout')
            ->where('store_id', $storeId)->where('business_date', $today)
            ->where('remain_num', '=', 0)->column('product_id');
        $ext = Db::name('catering_dish')->where('is_del', 0)->column('*', 'product_id');
        // 仅取上架商品及其 SKU（避免全表扫描 pt_normal_sku 与下架商品进入菜单）
        $products = Db::name('product_center')->where('is_del', 0)->where('is_show', 1)
            ->field('id,store_name,cate_id,is_show')->column('*', 'id');
        $skus = [];
        $productIds = array_keys($products);
        foreach (array_chunk($productIds, 500) as $chunk) {
            if (!$chunk) {
                continue;
            }
            $rows = Db::name('pt_normal_sku')->where('product_id', 'in', $chunk)
                ->field('product_id,unique_code,price,vip_price,stock,image')->select()->toArray();
            $skus = array_merge($skus, $rows);
        }
        $result = [];
        foreach ($skus as $sku) {
            $pid = (int)$sku['product_id'];
            if (!isset($products[$pid])) {
                continue;
            }
            $p = $products[$pid];
            $result[] = [
                'product_id'  => $pid,
                'unique_code' => $sku['unique_code'],
                'price'       => $sku['price'],
                'vip_price'   => $sku['vip_price'],
                'stock'       => $sku['stock'],
                'image'       => $sku['image'],
                'store_name'  => $p['store_name'],
                'cate_id'     => $p['cate_id'],
                'is_show'     => $p['is_show'],
                'dish_ext'    => $ext[$pid] ?? null,
                'sku_unique'  => (string)$sku['unique_code'],
                'soldout'     => in_array($pid, $soldout, true) || (int)$sku['stock'] === 0,
            ];
        }
        // 结构化返回：分类（按商品分类聚合）+ 菜品行 + 档口，供三端统一消费
        $cateIds = array_values(array_unique(array_filter(array_map(static fn($r) => (int)$r['cate_id'], $result))));
        $cateRows = $cateIds
            ? Db::name('store_category')->where('id', 'in', $cateIds)->column('*', 'id')
            : [];
        $categories = [];
        foreach ($cateIds as $cid) {
            $cateRow = $cateRows[$cid] ?? [];
            $categories[] = ['id' => $cid, 'name' => (string)($cateRow['cate_name'] ?? $cateRow['name'] ?? '默认分类')];
        }
        $stations = Db::name('catering_station')->where('store_id', $storeId)->select()->toArray();
        return ['categories' => $categories, 'dishes' => $result, 'stations' => $stations];
    }

    public function saveOptionGroup(int $id, array $data): int
    {
        $now = time();
        $row = [
            'name'       => (string)($data['name'] ?? ''),
            'is_required' => (int)($data['is_required'] ?? 0),
            'is_multi'   => (int)($data['is_multi'] ?? 0),
            'options'    => json_encode(array_values((array)($data['options'] ?? [])), JSON_UNESCAPED_UNICODE),
            'sort'       => (int)($data['sort'] ?? 0),
            'update_time' => $now,
        ];
        if ($id > 0) {
            Db::name('catering_option_group')->where('id', $id)->update($row);
            return $id;
        }
        $row['add_time'] = $now;
        Db::name('catering_option_group')->insert($row);
        return (int)Db::name('catering_option_group')->order('id', 'desc')->value('id');
    }

    public function saveStation(int $storeId, int $id, array $data): int
    {
        $now = time();
        $row = [
            'store_id'   => $storeId,
            'station_code' => (string)($data['station_code'] ?? ''),
            'name'       => (string)($data['name'] ?? ''),
            'printer_id' => (int)($data['printer_id'] ?? 0),
            'backup_printer_id' => (int)($data['backup_printer_id'] ?? 0),
            'update_time' => $now,
        ];
        if ($id > 0) {
            Db::name('catering_station')->where('id', $id)->where('store_id', $storeId)->update($row);
            return $id;
        }
        $row['add_time'] = $now;
        Db::name('catering_station')->insert($row);
        return (int)Db::name('catering_station')->where('store_id', $storeId)->order('id', 'desc')->value('id');
    }

    /**
     * 估清：设置当日剩余份数（条件更新防并发超卖，方案 R8）
     * remain_num <= 0 即停售；恢复传正数
     */
    public function setSoldout(int $storeId, int $productId, int $remainNum, int $operatorId): void
    {
        $today = (int)date('Ymd');
        $now = time();
        // 负数 = 恢复供应（删除今日估清记录，回到不限量）
        if ($remainNum < 0) {
            Db::name('catering_soldout')
                ->where('store_id', $storeId)->where('product_id', $productId)->where('business_date', $today)
                ->delete();
            return;
        }
        $affected = Db::name('catering_soldout')
            ->where('store_id', $storeId)->where('product_id', $productId)->where('business_date', $today)
            ->update(['remain_num' => $remainNum, 'operator_id' => $operatorId, 'update_time' => $now]);
        if ($affected === 0) {
            try {
                Db::name('catering_soldout')->insert([
                    'store_id' => $storeId, 'product_id' => $productId, 'business_date' => $today,
                    'remain_num' => $remainNum, 'operator_id' => $operatorId, 'add_time' => $now, 'update_time' => $now,
                ]);
            } catch (\Throwable $e) {
                Db::name('catering_soldout')
                    ->where('store_id', $storeId)->where('product_id', $productId)->where('business_date', $today)
                    ->update(['remain_num' => $remainNum, 'operator_id' => $operatorId, 'update_time' => $now]);
            }
        }
    }

    /**
     * 下单扣减估清（估清与 SKU 库存并行：估清按份数条件扣减）
     */
    public function decSoldout(int $storeId, int $productId, int $num): bool
    {
        $today = (int)date('Ymd');
        $row = Db::name('catering_soldout')
            ->where('store_id', $storeId)->where('product_id', $productId)->where('business_date', $today)
            ->find();
        if (!$row) {
            return true; // 未配置估清即不限量
        }
        return Db::name('catering_soldout')
            ->where('id', (int)$row['id'])
            ->where('remain_num', '>=', $num)
            ->dec('remain_num', $num)->update() > 0;
    }

    public function incSoldout(int $storeId, int $productId, int $num): void
    {
        $today = (int)date('Ymd');
        Db::name('catering_soldout')
            ->where('store_id', $storeId)->where('product_id', $productId)->where('business_date', $today)
            ->inc('remain_num', $num)->update();
    }
}
