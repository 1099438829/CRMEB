<?php
// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
declare(strict_types=1);

/**
 * v8.0.5：eb_catering_order 增加桌台号字段（餐饮订单落桌台号，修补 POS/小程序下单丢失桌台）
 * 仅在餐饮插件表存在时执行；findSql 预检查，可重复执行
 */
return [
    'update_sql' => [
        [
            'type'    => 3,
            'table'   => 'catering_order',
            'field'   => 'table_no',
            'findSql' => "SELECT 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '@table') OR EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '@table' AND COLUMN_NAME = 'table_no')",
            'sql'     => "ALTER TABLE @table ADD COLUMN `table_no` varchar(32) NOT NULL DEFAULT '' COMMENT '桌台号快照（堂食）' AFTER `session_id`",
        ],
    ],
];
