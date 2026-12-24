<?php
declare(strict_types=1);

namespace modules\product\catering\model;

use think\Model;

/**
 * 餐饮收款分笔模型（支付合同业务源，方案 C3）
 * 访问器向 PayRecordServices 暴露 pay_price / paid / pay_type 合同口径字段
 */
class CateringPaymentModel extends Model
{
    protected $name = 'catering_payment';
    protected $append = ['pay_price', 'paid', 'pay_type'];

    public function getPayPriceAttr($value, $data): string
    {
        return (string)($data['amount'] ?? '0.00');
    }

    public function getPaidAttr($value, $data): int
    {
        return (string)($data['status'] ?? '') === 'success' ? 1 : 0;
    }

    public function getPayTypeAttr($value, $data): string
    {
        return (string)($data['channel'] ?? '');
    }
}
