<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 计价服务（方案 1.4：金额一律服务端计算）
 * 会员价沿用 SKU vip_price；平台团购券抵扣在 PaymentService 的 tender 中处理
 */
class BillService
{
    /**
     * 构建菜品行（含服务端定价）
     * @param array $items [{product_id, sku_unique, num, options, note}]
     */
    public function buildLines(int $storeId, array $items, int $uid): array
    {
        $lines = [];
        foreach ($items as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $skuUnique = (string)($item['sku_unique'] ?? '');
            $num = (int)($item['num'] ?? 0);
            if ($productId <= 0 || $num <= 0) {
                throw new \think\Exception('菜品参数不合法');
            }
            if ($skuUnique === '') {
                // 未指定规格时回退到该商品首个 SKU（单规格菜品前端无须传码）
                $sku = Db::name('pt_normal_sku')->where('product_id', $productId)->order('id', 'asc')->find();
            } else {
                $sku = Db::name('pt_normal_sku')->where('product_id', $productId)
                    ->where('unique_code', $skuUnique)->find();
            }
            if (!$sku) {
                throw new \think\Exception('菜品规格不存在');
            }
            $skuUnique = (string)$sku['unique_code'];
            $product = Db::name('product_center')->where('id', $productId)->where('is_del', 0)->find();
            if (!$product) {
                throw new \think\Exception('菜品不存在');
            }
            $price = (string)$sku['price'];
            if ($uid > 0 && bccomp((string)$sku['vip_price'], '0', 2) > 0) {
                $price = (string)$sku['vip_price'];
            }
            $dishExt = Db::name('catering_dish')->where('product_id', $productId)->find();
            $lines[] = [
                'product_id'  => $productId,
                'sku_unique'  => $skuUnique,
                'num'         => $num,
                'price'       => (string)$sku['price'],
                'true_price'  => $price,
                'store_name'  => (string)$product['store_name'],
                'image'       => (string)($sku['image'] ?? ''),
                'station_code' => (string)($dishExt['station_code'] ?? ''),
                'options'     => (array)($item['options'] ?? []),
                'note'        => (string)($item['note'] ?? ''),
            ];
        }
        return $lines;
    }

    public function sumLines(array $lines): array
    {
        $total = '0.00';
        $pay = '0.00';
        foreach ($lines as $line) {
            $total = bcadd($total, bcmul((string)$line['price'], (string)$line['num'], 2), 2);
            $pay = bcadd($pay, bcmul((string)$line['true_price'], (string)$line['num'], 2), 2);
        }
        return ['total_price' => $total, 'pay_price' => $pay];
    }

    /**
     * 结账应收：原价、会员优惠、券抵扣（券为结账减价，写 coupon_price，见方案 3.6）
     */
    public function payable(string $orderNo, string $couponPrice = '0.00'): array
    {
        $items = Db::name('catering_order_item')->where('order_no', $orderNo)->where('is_del', 0)->select()->toArray();
        $total = '0.00';
        $pay = '0.00';
        foreach ($items as $row) {
            $oi = Db::name('order_item')->find((int)$row['item_id']);
            $num = (int)($oi['cart_num'] ?? 0) - (int)$row['voided_num'];
            if ($num <= 0) {
                continue;
            }
            $snap = is_string($oi['snapshot'] ?? null) ? (json_decode((string)$oi['snapshot'], true) ?: []) : [];
            $total = bcadd($total, bcmul((string)($snap['original_price'] ?? $oi['price'] ?? '0'), (string)$num, 2), 2);
            $pay = bcadd($pay, bcmul((string)($oi['price'] ?? '0'), (string)$num, 2), 2);
        }
        $coupon = bccomp($couponPrice, '0', 2) > 0 ? $couponPrice : '0.00';
        $pay = bcsub($pay, $coupon, 2);
        if (bccomp($pay, '0', 2) < 0) {
            $pay = '0.00';
        }
        return ['total_price' => $total, 'coupon_price' => $coupon, 'pay_price' => $pay];
    }

    /**
     * 优惠券抵扣（方案 4.2：沿用原生 OrderComputedServices::useCouponId）
     * @param bool $isCreate true=下单占用券，false=试算
     * @return array ['pay_price' => 折后应付|null, 'coupon_price' => 券抵扣]
     */
    public function applyCoupon(string $orderNo, int $couponUserId, int $uid, bool $isCreate): array
    {
        if ($couponUserId <= 0 || $uid <= 0) {
            return ['pay_price' => null, 'coupon_price' => '0.00'];
        }
        $items = Db::name('catering_order_item')->where('order_no', $orderNo)->where('is_del', 0)->select()->toArray();
        $cartInfo = [];
        $base = '0.00';
        foreach ($items as $row) {
            $oi = Db::name('order_item')->find((int)$row['item_id']);
            $num = (int)($oi['cart_num'] ?? 0) - (int)$row['voided_num'];
            if ($num <= 0) {
                continue;
            }
            $product = Db::name('product_center')->where('id', (int)$oi['product_id'])->find();
            $truePrice = (string)($oi['price'] ?? '0');
            $base = bcadd($base, bcmul($truePrice, (string)$num, 2), 2);
            $cartInfo[] = [
                'product_id'  => (int)$oi['product_id'],
                'truePrice'   => $truePrice,
                'cart_num'    => $num,
                'productInfo' => ['cate_id' => (string)($product['cate_id'] ?? '')],
            ];
        }
        if (!$cartInfo) {
            return ['pay_price' => null, 'coupon_price' => '0.00'];
        }
        [$payPrice, $couponPrice] = app(\app\services\order\OrderComputedServices::class)
            ->useCouponId($couponUserId, $uid, $cartInfo, $base, $isCreate);
        return ['pay_price' => (string)$payPrice, 'coupon_price' => (string)$couponPrice];
    }

    /** 未收余额 = 应收 − 成功分笔 − 处理中分笔（方案 3.6） */
    public function remaining(string $orderNo): string
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->find();
        if (!$order) {
            throw new \think\Exception('订单不存在');
        }
        $center = Db::name('order_center')->where('order_no', $orderNo)->find();
        $payable = (string)($center['pay_price'] ?? '0.00');
        $paid = '0.00';
        $rows = Db::name('catering_payment')->where('order_no', $orderNo)->where('is_del', 0)
            ->where('status', 'in', ['success', 'paying', 'unknown'])->select()->toArray();
        foreach ($rows as $row) {
            $paid = bcadd($paid, (string)$row['amount'], 2);
        }
        $remaining = bcsub($payable, $paid, 2);
        return bccomp($remaining, '0', 2) > 0 ? $remaining : '0.00';
    }
}
