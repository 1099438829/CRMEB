<?php
// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
declare(strict_types=1);

/**
 * v8.0.4：eb_order_center 增加餐饮订单类型字段（餐饮方案 C1）
 * type=3 加字段，findSql 预检查存在即跳过，可重复执行
 */
return [
    'update_sql' => [
        [
            'type'    => 3,
            'table'   => 'order_center',
            'field'   => 'order_type',
            'findSql' => "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '@table' AND COLUMN_NAME = 'order_type'",
            'sql'     => "ALTER TABLE @table ADD COLUMN `order_type` varchar(32) NOT NULL DEFAULT '' COMMENT '餐饮订单类型: 空=非餐饮/dine_in 堂食/takeaway 自提/delivery 外卖' AFTER `source_type`",
        ],
    ],
];
