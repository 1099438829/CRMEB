<?php
declare(strict_types=1);

namespace modules\product\catering\dao;

use modules\product\catering\model\CateringPaymentModel;

/**
 * 收款分笔 DAO（PayRecordServices::source 注册源约定：getDb() 返回模型查询）
 */
class PaymentDao
{
    public function getDb(): \think\db\Query
    {
        return (new CateringPaymentModel())->db();
    }
}
