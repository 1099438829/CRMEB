<?php
// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace modules\product\catering;

use app\services\order\OrderLifecycleServices;
use crmeb\trade\product\BaseProductTypeHandler;
use modules\product\catering\service\AnnounceService;
use modules\product\catering\service\PrintService;
use think\facade\Db;

/**
 * 餐饮订单产品类型 Handler
 * 订单级类型：商品与 SKU 复用实物商品（eb_product_center + eb_pt_normal_sku），
 * 履约与订单扩展自实现（eb_catering_order / eb_catering_order_item）
 */
class Handler extends BaseProductTypeHandler
{
    public function getTypeKey(): string
    {
        return 'catering';
    }

    public function getOrderSourceType(): string
    {
        return 'catering_order';
    }

    public function getTypeName(): string
    {
        return '餐饮订单';
    }

    public function isVirtual(): bool
    {
        return true;
    }

    public function requiresShipping(): bool
    {
        return false;
    }

    /**
     * SKU 信息（菜品即实物商品 SKU，唯一码即 sku_unique）
     */
    public function getSkuInfo(int $productId, string $skuUnique): ?array
    {
        $sku = Db::name('pt_normal_sku')
            ->where('product_id', $productId)
            ->where('unique_code', $skuUnique)
            ->find();
        return $sku ?: null;
    }

    public function decStock(int $productId, string $skuUnique, int $num): bool
    {
        $sku = $this->getSkuInfo($productId, $skuUnique);
        if (!$sku) {
            return false;
        }
        if ((int)$sku['stock'] < 0) {
            return true; // 负数库存视为不限量
        }
        return Db::name('pt_normal_sku')
            ->where('id', (int)$sku['id'])
            ->where('stock', '>=', $num)
            ->dec('stock', $num)
            ->update() > 0;
    }

    public function incStock(int $productId, string $skuUnique, int $num): bool
    {
        $sku = $this->getSkuInfo($productId, $skuUnique);
        if (!$sku) {
            return false;
        }
        if ((int)$sku['stock'] < 0) {
            return true;
        }
        Db::name('pt_normal_sku')->where('id', (int)$sku['id'])->inc('stock', $num)->update();
        return true;
    }

    /**
     * 创建订单扩展行（幂等：OrderService 预写时只补缺）
     * @return int 扩展行ID
     */
    public function createOrderExtend(string $orderNo, array $cartInfo, array $context): int
    {
        $exists = Db::name('catering_order')->where('order_no', $orderNo)->find();
        if ($exists) {
            return (int)$exists['id'];
        }
        $now = time();
        $data = [
            'order_no'    => $orderNo,
            'store_id'    => (int)($context['store_id'] ?? 0),
            'order_type'  => (string)($context['order_type'] ?? 'dine_in'),
            'table_no'    => (string)($context['table_no'] ?? ''),
            'session_id'  => (int)($context['session_id'] ?? 0),
            'status'      => 'processing',
            'pay_status'  => 0,
            'people_num'  => (int)($context['people_num'] ?? 0),
            'add_time'    => $now,
            'update_time' => $now,
        ];
        Db::name('catering_order')->insert($data);
        return (int)Db::name('catering_order')->where('order_no', $orderNo)->value('id');
    }

    /**
     * 支付成功履约：日志/赠券/资金流水由订单生命周期统一处理，
     * 餐饮侧补结账单打印与收款播报
     */
    public function fulfillOrder(string $orderNo, array $orderInfo): bool
    {
        app()->make(OrderLifecycleServices::class)->handlePaySuccess($orderInfo);

        try {
            app()->make(PrintService::class)->enqueueByOrder($orderNo, 'checkout', []);
            $payPrice = (string)($orderInfo['pay_price'] ?? '0.00');
            if (bccomp($payPrice, '0', 2) > 0) {
                app()->make(AnnounceService::class)->enqueue(
                    'payment',
                    sprintf('收款%s元', $payPrice),
                    $orderNo
                );
            }
        } catch (\Throwable $e) {
            \think\facade\Log::error('[Catering] 履约后置打印播报失败 order_no=' . $orderNo . ' ' . $e->getMessage());
        }
        return true;
    }
}
