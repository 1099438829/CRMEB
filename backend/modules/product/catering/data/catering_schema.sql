CREATE TABLE IF NOT EXISTS `eb_catering_store` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID eb_system_store.id',
  `dine_pay_mode` varchar(32) NOT NULL DEFAULT 'postpay' COMMENT '堂食付款方式: postpay/prepay',
  `open_mode` varchar(32) NOT NULL DEFAULT 'staff' COMMENT '开台方式: staff/self',
  `round_confirm` tinyint(1) NOT NULL DEFAULT '1' COMMENT '扫码点餐是否需店员确认',
  `auto_accept` tinyint(1) NOT NULL DEFAULT '0' COMMENT '自提订单是否自动接单',
  `day_cutoff` varchar(8) NOT NULL DEFAULT '04:00' COMMENT '营业日切换时间',
  `pay_timeout_min` int NOT NULL DEFAULT '15' COMMENT '自提未支付取消分钟数',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_id` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='门店餐饮设置表';

CREATE TABLE IF NOT EXISTS `eb_catering_area` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '区域名称',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_store_id_is_del` (`store_id`,`is_del`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='桌台区域表';

CREATE TABLE IF NOT EXISTS `eb_catering_table` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `area_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '区域ID',
  `table_no` varchar(32) NOT NULL DEFAULT '' COMMENT '桌号，软删除时改写为 桌号#ID 以释放唯一键',
  `seats` int NOT NULL DEFAULT '0' COMMENT '座位数',
  `status` varchar(32) NOT NULL DEFAULT 'enabled' COMMENT '状态: enabled/disabled',
  `session_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '当前就餐会话ID，0为空闲',
  `need_clean` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否待清台',
  `qr_version` int NOT NULL DEFAULT '1' COMMENT '桌码版本，换码后旧码失效',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_id_table_no` (`store_id`,`table_no`),
  KEY `idx_store_id_area_id` (`store_id`,`area_id`),
  KEY `idx_session_id` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='桌台表';

CREATE TABLE IF NOT EXISTS `eb_catering_session` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `session_no` varchar(32) NOT NULL DEFAULT '' COMMENT '就餐会话号',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `main_table_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '主桌台ID',
  `guest_num` int NOT NULL DEFAULT '0' COMMENT '就餐人数',
  `status` varchar(32) NOT NULL DEFAULT 'opened' COMMENT '状态: opened/dining/paid/closed/canceled/merged',
  `merged_to_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '拼台后并入的会话ID',
  `open_source` varchar(32) NOT NULL DEFAULT 'pos' COMMENT '开台来源: pos/staff/mini',
  `open_admin_id` int NOT NULL DEFAULT '0' COMMENT '开台员工账号ID',
  `open_uid` int NOT NULL DEFAULT '0' COMMENT '开台顾客ID',
  `business_date` int NOT NULL DEFAULT '0' COMMENT '营业日 yyyymmdd',
  `version` int NOT NULL DEFAULT '0' COMMENT '乐观锁版本',
  `open_time` int NOT NULL DEFAULT '0' COMMENT '开台时间',
  `close_time` int NOT NULL DEFAULT '0' COMMENT '清台时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_session_no` (`session_no`),
  KEY `idx_store_id_status` (`store_id`,`status`),
  KEY `idx_store_id_business_date` (`store_id`,`business_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='就餐会话表';

CREATE TABLE IF NOT EXISTS `eb_catering_session_table` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `session_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '就餐会话ID',
  `table_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '桌台ID',
  `reason` varchar(32) NOT NULL DEFAULT 'open' COMMENT '占用原因: open/merge/transfer',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '操作人ID',
  `join_time` int NOT NULL DEFAULT '0' COMMENT '占用开始时间',
  `leave_time` int NOT NULL DEFAULT '0' COMMENT '释放时间，0为占用中',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_session_id` (`session_id`),
  KEY `idx_table_id_leave_time` (`table_id`,`leave_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='桌台占用轨迹表';
CREATE TABLE IF NOT EXISTS `eb_catering_order` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '订单号，同 eb_order_center.order_no',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `session_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '就餐会话ID，自提为0',
  `table_no` varchar(32) NOT NULL DEFAULT '' COMMENT '桌台号快照（堂食）',
  `order_type` varchar(32) NOT NULL DEFAULT '' COMMENT '订单类型: dine_in/takeaway',
  `status` varchar(32) NOT NULL DEFAULT '' COMMENT '履约状态: open/settling/paid/pending_payment/pending_accept/preparing/ready/finished/rejected/canceled',
  `source` varchar(32) NOT NULL DEFAULT '' COMMENT '下单来源: mini/pos/staff',
  `business_date` int NOT NULL DEFAULT '0' COMMENT '营业日 yyyymmdd',
  `pickup_no` varchar(16) NOT NULL DEFAULT '' COMMENT '取餐号',
  `round_count` int NOT NULL DEFAULT '0' COMMENT '已下单轮次',
  `paid_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '已成功收款合计',
  `held` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否挂单',
  `split_from` varchar(32) NOT NULL DEFAULT '' COMMENT '部分结算时的来源订单号',
  `terminal_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '下单终端ID',
  `cashier_id` int NOT NULL DEFAULT '0' COMMENT '收银员账号ID',
  `lock_version` int NOT NULL DEFAULT '0' COMMENT '乐观锁版本',
  `accept_time` int NOT NULL DEFAULT '0' COMMENT '接单时间',
  `ready_time` int NOT NULL DEFAULT '0' COMMENT '出餐时间',
  `finish_time` int NOT NULL DEFAULT '0' COMMENT '完成时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_store_date_type` (`store_id`,`business_date`,`order_type`),
  KEY `idx_store_id_status` (`store_id`,`status`),
  KEY `idx_session_id` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='餐饮订单扩展表';

CREATE TABLE IF NOT EXISTS `eb_catering_order_item` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `item_id` int unsigned NOT NULL DEFAULT '0' COMMENT '菜品行ID eb_order_item.id',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '当前所属订单号',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `round_no` int NOT NULL DEFAULT '1' COMMENT '第几轮下单',
  `sku_unique` varchar(32) NOT NULL DEFAULT '' COMMENT '规格唯一码',
  `station_code` varchar(32) NOT NULL DEFAULT '' COMMENT '出品档口编码',
  `kitchen_status` varchar(32) NOT NULL DEFAULT 'pending' COMMENT '出品状态: pending/sent/preparing/served',
  `voided_num` int NOT NULL DEFAULT '0' COMMENT '已退菜份数',
  `options` json DEFAULT NULL COMMENT '口味做法快照',
  `note` varchar(255) NOT NULL DEFAULT '' COMMENT '顾客备注',
  `void_reason` varchar(500) NOT NULL DEFAULT '' COMMENT '退菜原因',
  `add_source` varchar(32) NOT NULL DEFAULT '' COMMENT '添加来源: mini/pos/staff',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '添加人ID',
  `serve_time` int NOT NULL DEFAULT '0' COMMENT '上菜时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_item_id` (`item_id`),
  KEY `idx_order_no` (`order_no`),
  KEY `idx_store_station_status` (`store_id`,`station_code`,`kitchen_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='餐饮菜品行扩展表';

CREATE TABLE IF NOT EXISTS `eb_catering_dish` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `product_id` int NOT NULL DEFAULT '0' COMMENT '商品ID eb_product_center.id',
  `status` varchar(32) NOT NULL DEFAULT 'off' COMMENT '点餐端状态: on/off',
  `station_code` varchar(32) NOT NULL DEFAULT '' COMMENT '出品档口编码',
  `option_group_ids` json DEFAULT NULL COMMENT '口味做法组ID列表',
  `track_stock` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否扣减规格库存',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_product_id` (`product_id`),
  KEY `idx_status_sort` (`status`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='菜品扩展表';

CREATE TABLE IF NOT EXISTS `eb_catering_option_group` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '组名称，如辣度',
  `is_required` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否必选',
  `is_multi` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否多选',
  `options` json DEFAULT NULL COMMENT '选项列表',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='口味做法组表';

CREATE TABLE IF NOT EXISTS `eb_catering_station` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `station_code` varchar(32) NOT NULL DEFAULT '' COMMENT '档口编码',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '档口名称',
  `printer_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '主打印机ID',
  `backup_printer_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '备用打印机ID',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_id_station_code` (`store_id`,`station_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='出品档口表';

CREATE TABLE IF NOT EXISTS `eb_catering_soldout` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `product_id` int NOT NULL DEFAULT '0' COMMENT '商品ID',
  `sku_unique` varchar(32) NOT NULL DEFAULT '' COMMENT '规格唯一码，空表示整个菜品',
  `business_date` int NOT NULL DEFAULT '0' COMMENT '营业日，0表示长期估清',
  `remain_num` int NOT NULL DEFAULT '0' COMMENT '剩余可售份数，0表示售罄',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '操作人ID',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否已恢复销售',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_sku_date` (`store_id`,`product_id`,`sku_unique`,`business_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='门店估清表';
CREATE TABLE IF NOT EXISTS `eb_catering_payment` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `payment_no` varchar(32) NOT NULL DEFAULT '' COMMENT '分笔单号，同时作为渠道商户订单号',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '订单号',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `channel` varchar(32) NOT NULL DEFAULT '' COMMENT '渠道: cash/weixin/alipay/unionpay/yue/voucher',
  `scene` varchar(32) NOT NULL DEFAULT '' COMMENT '场景: jsapi/codepay/cash/balance/voucher',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '本笔抵账金额',
  `tendered` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '现金实收',
  `change_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '找零',
  `status` varchar(32) NOT NULL DEFAULT 'paying' COMMENT '状态: paying/success/failed/closed/unknown',
  `channel_trade_no` varchar(64) NOT NULL DEFAULT '' COMMENT '渠道交易号或代金券号',
  `context` json DEFAULT NULL COMMENT '支付身份与渠道应答摘要，不含付款码和密钥',
  `idem_key` varchar(64) NOT NULL DEFAULT '' COMMENT '幂等键，必填，客户端未传时取分笔单号',
  `shift_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '班次ID',
  `terminal_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '终端ID',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '操作人ID',
  `business_date` int NOT NULL DEFAULT '0' COMMENT '营业日 yyyymmdd',
  `pay_time` int NOT NULL DEFAULT '0' COMMENT '成功时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payment_no` (`payment_no`),
  UNIQUE KEY `uk_store_id_idem_key` (`store_id`,`idem_key`),
  KEY `idx_order_no` (`order_no`),
  KEY `idx_channel_trade_no` (`channel_trade_no`),
  KEY `idx_status_add_time` (`status`,`add_time`),
  KEY `idx_store_date_shift` (`store_id`,`business_date`,`shift_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='餐饮收款分笔表';

CREATE TABLE IF NOT EXISTS `eb_catering_payment_refund` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `refund_no` varchar(48) NOT NULL DEFAULT '' COMMENT '渠道退款单号，由退款来源和分笔ID确定性生成',
  `payment_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '原分笔ID',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '订单号',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `refund_order_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '中台退款单ID，0表示收款撤销',
  `channel` varchar(32) NOT NULL DEFAULT '' COMMENT '渠道: cash/weixin/alipay/unionpay/yue/voucher',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '退款金额',
  `status` varchar(32) NOT NULL DEFAULT 'pending' COMMENT '状态: pending/processing/success/failed/manual',
  `channel_refund_id` varchar(64) NOT NULL DEFAULT '' COMMENT '渠道退款号',
  `last_error` varchar(500) NOT NULL DEFAULT '' COMMENT '失败说明',
  `shift_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '班次ID',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '操作人ID',
  `business_date` int NOT NULL DEFAULT '0' COMMENT '退款发生营业日',
  `refund_time` int NOT NULL DEFAULT '0' COMMENT '退款成功时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_refund_no` (`refund_no`),
  KEY `idx_payment_id` (`payment_id`),
  KEY `idx_refund_order_id` (`refund_order_id`),
  KEY `idx_status_add_time` (`status`,`add_time`),
  KEY `idx_store_date_shift` (`store_id`,`business_date`,`shift_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='餐饮分笔退款表';

CREATE TABLE IF NOT EXISTS `eb_catering_shift` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `shift_no` varchar(32) NOT NULL DEFAULT '' COMMENT '班次号',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `terminal_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '终端ID',
  `admin_id` int NOT NULL DEFAULT '0' COMMENT '收银员账号ID',
  `status` varchar(32) NOT NULL DEFAULT 'open' COMMENT '状态: open/closed',
  `open_key` bigint unsigned DEFAULT NULL COMMENT '开班中等于终端ID，交班后置NULL，保证一台终端只有一个未交班次',
  `opening_cash` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '备用金',
  `expected_cash` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '应有现金',
  `counted_cash` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '实点现金',
  `diff_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '长短款',
  `summary` json DEFAULT NULL COMMENT '交班时按渠道汇总快照',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `open_time` int NOT NULL DEFAULT '0' COMMENT '开班时间',
  `close_time` int NOT NULL DEFAULT '0' COMMENT '交班时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_shift_no` (`shift_no`),
  UNIQUE KEY `uk_open_key` (`open_key`),
  KEY `idx_store_id_open_time` (`store_id`,`open_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='交接班表';

CREATE TABLE IF NOT EXISTS `eb_catering_recon_diff` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `channel` varchar(32) NOT NULL DEFAULT '' COMMENT '渠道: weixin/alipay/unionpay',
  `bill_date` int NOT NULL DEFAULT '0' COMMENT '账单日 yyyymmdd',
  `payment_no` varchar(32) NOT NULL DEFAULT '' COMMENT '分笔单号或退款单号',
  `channel_trade_no` varchar(64) NOT NULL DEFAULT '' COMMENT '渠道交易号',
  `local_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '本地金额',
  `channel_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '渠道金额',
  `diff_type` varchar(32) NOT NULL DEFAULT '' COMMENT '差异类型: local_only/channel_only/amount',
  `handle_status` varchar(32) NOT NULL DEFAULT 'open' COMMENT '处理状态: open/handled',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '处理说明',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bill_trade` (`channel`,`bill_date`,`channel_trade_no`,`payment_no`),
  KEY `idx_handle_status` (`handle_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='对账差异表';
CREATE TABLE IF NOT EXISTS `eb_catering_terminal` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `terminal_type` varchar(32) NOT NULL DEFAULT 'pos' COMMENT '类型: pos/print_agent/kds',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '终端名称',
  `device_code` varchar(64) NOT NULL DEFAULT '' COMMENT '设备编码',
  `secret_hash` varchar(255) NOT NULL DEFAULT '' COMMENT '设备密钥哈希',
  `status` varchar(32) NOT NULL DEFAULT 'enabled' COMMENT '状态: enabled/disabled',
  `last_seen_time` int NOT NULL DEFAULT '0' COMMENT '最近心跳时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_device_code` (`device_code`),
  KEY `idx_store_id` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='门店终端表';

CREATE TABLE IF NOT EXISTS `eb_catering_printer` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '打印机名称',
  `driver` varchar(32) NOT NULL DEFAULT '' COMMENT '驱动: yilianyun/feieyun/escpos_lan/escpos_usb',
  `device_addr` varchar(128) NOT NULL DEFAULT '' COMMENT '云打印机编号或局域网地址端口',
  `agent_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '本地打印代理终端ID，云打印为0',
  `copies` int NOT NULL DEFAULT '1' COMMENT '联数',
  `paper_width` int NOT NULL DEFAULT '80' COMMENT '纸宽毫米: 58/80',
  `status` varchar(32) NOT NULL DEFAULT 'enabled' COMMENT '状态: enabled/disabled',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_store_id` (`store_id`),
  KEY `idx_agent_id` (`agent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='餐饮打印机表';

CREATE TABLE IF NOT EXISTS `eb_catering_print_job` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `job_key` varchar(64) NOT NULL DEFAULT '' COMMENT '任务幂等键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `printer_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '打印机ID',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '订单号',
  `ticket_type` varchar(32) NOT NULL DEFAULT '' COMMENT '票据: kitchen/void/transfer/rush/pre_bill/receipt/shift',
  `ticket_no` int NOT NULL DEFAULT '0' COMMENT '打印机当日流水号',
  `payload` json DEFAULT NULL COMMENT '票面内容快照',
  `status` varchar(32) NOT NULL DEFAULT 'pending' COMMENT '状态: pending/sending/sent/printed/failed/uncertain/canceled',
  `attempts` int NOT NULL DEFAULT '0' COMMENT '尝试次数',
  `next_time` int NOT NULL DEFAULT '0' COMMENT '下次可领取时间',
  `lease_token` varchar(32) NOT NULL DEFAULT '' COMMENT '租约标识',
  `lease_until` int NOT NULL DEFAULT '0' COMMENT '租约到期时间',
  `provider_job_id` varchar(128) NOT NULL DEFAULT '' COMMENT '云端打印单号',
  `last_error` varchar(500) NOT NULL DEFAULT '' COMMENT '脱敏失败说明',
  `reprint_of` bigint unsigned NOT NULL DEFAULT '0' COMMENT '补打的原任务ID',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '补打操作人ID',
  `sent_time` int NOT NULL DEFAULT '0' COMMENT '提交成功时间',
  `print_time` int NOT NULL DEFAULT '0' COMMENT '确认出纸时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_job_key` (`job_key`),
  KEY `idx_status_next_time` (`status`,`next_time`),
  KEY `idx_printer_id_status` (`printer_id`,`status`),
  KEY `idx_order_no` (`order_no`),
  KEY `idx_store_id_add_time` (`store_id`,`add_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='打印任务表';

CREATE TABLE IF NOT EXISTS `eb_catering_staff` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `admin_id` int NOT NULL DEFAULT '0' COMMENT '后台账号ID，用于POS和后台',
  `uid` int NOT NULL DEFAULT '0' COMMENT '小程序用户ID，用于商家小程序',
  `role` varchar(32) NOT NULL DEFAULT 'cashier' COMMENT '门店角色: cashier/manager',
  `pin_hash` varchar(255) NOT NULL DEFAULT '' COMMENT '授权码哈希',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否启用',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_admin_uid` (`store_id`,`admin_id`,`uid`),
  KEY `idx_admin_id` (`admin_id`),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='门店员工角色表';

CREATE TABLE IF NOT EXISTS `eb_catering_audit` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `action` varchar(32) NOT NULL DEFAULT '' COMMENT '动作: void_item/refund/cancel_checkout/open_drawer/reprint/shift_close/soldout/transfer/merge',
  `target_type` varchar(32) NOT NULL DEFAULT '' COMMENT '对象类型: order/session/payment/dish/shift',
  `target_no` varchar(32) NOT NULL DEFAULT '' COMMENT '对象单号或ID',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '操作人ID',
  `approver_id` int NOT NULL DEFAULT '0' COMMENT '授权人ID',
  `terminal_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '终端ID',
  `detail` json DEFAULT NULL COMMENT '变更明细',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '操作时间',
  PRIMARY KEY (`id`),
  KEY `idx_store_id_add_time` (`store_id`,`add_time`),
  KEY `idx_target` (`target_type`,`target_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='餐饮操作审计表';

CREATE TABLE IF NOT EXISTS `eb_catering_event` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `seq` bigint unsigned NOT NULL DEFAULT '0' COMMENT '门店内递增序号',
  `event_type` varchar(32) NOT NULL DEFAULT '' COMMENT '事件类型，见接口清单',
  `payload` json DEFAULT NULL COMMENT '事件内容',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_id_seq` (`store_id`,`seq`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='推送事件表';

CREATE TABLE IF NOT EXISTS `eb_catering_sequence` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `name` varchar(32) NOT NULL DEFAULT '' COMMENT '序列名: event/pickup/ticket_打印机ID',
  `business_date` int NOT NULL DEFAULT '0' COMMENT '营业日，事件序列固定0',
  `current_value` bigint unsigned NOT NULL DEFAULT '0' COMMENT '当前值',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_name_date` (`store_id`,`name`,`business_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='门店流水号表';

CREATE TABLE IF NOT EXISTS `eb_catering_request` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `idem_key` varchar(64) NOT NULL DEFAULT '' COMMENT '幂等键',
  `route` varchar(128) NOT NULL DEFAULT '' COMMENT '接口标识',
  `response` json DEFAULT NULL COMMENT '首次处理结果',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_id_idem_key` (`store_id`,`idem_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='写接口幂等记录表';
CREATE TABLE IF NOT EXISTS `eb_catering_platform_shop` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '平台: meituan/taobao_flash/jd_now/douyin/dianping',
  `channel` varchar(32) NOT NULL DEFAULT 'delivery' COMMENT '业务: delivery 外卖/groupbuy 团购',
  `platform_shop_id` varchar(64) NOT NULL DEFAULT '' COMMENT '平台门店ID',
  `platform_shop_name` varchar(128) NOT NULL DEFAULT '' COMMENT '平台门店名称',
  `auth_status` varchar(32) NOT NULL DEFAULT 'pending' COMMENT '授权状态: pending/authorized/expired/revoked',
  `auth_info` json DEFAULT NULL COMMENT '授权凭据密文与到期时间，不含明文密钥',
  `auto_accept` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否自动接单',
  `accept_window_sec` int NOT NULL DEFAULT '60' COMMENT '自动接单判定超时秒数，超时转人工并告警',
  `capacity_per_hour` int NOT NULL DEFAULT '0' COMMENT '每小时接单产能上限，0=不限；超限自动拒单',
  `status` varchar(32) NOT NULL DEFAULT 'enabled' COMMENT '状态: enabled/disabled',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_platform_shop` (`platform`,`platform_shop_id`),
  KEY `idx_store_id` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='平台门店绑定表';

CREATE TABLE IF NOT EXISTS `eb_catering_platform_order` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '平台: meituan/taobao_flash/jd_now',
  `platform_order_id` varchar(64) NOT NULL DEFAULT '' COMMENT '平台订单号',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '本系统外卖订单号 eb_catering_order.order_no',
  `platform_status` varchar(32) NOT NULL DEFAULT '' COMMENT '平台侧状态原文',
  `accept_state` varchar(32) NOT NULL DEFAULT 'pending' COMMENT '接单状态: pending/auto_accepted/manual_accepted/rejected/canceled',
  `auto_decision` varchar(32) NOT NULL DEFAULT '' COMMENT '自动接单决策: accepted/rejected_reason',
  `deliver_type` varchar(32) NOT NULL DEFAULT '' COMMENT '配送方式: platform/merchant',
  `platform_fee` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '平台服务费（对账用）',
  `raw` json DEFAULT NULL COMMENT '平台报文快照，供对账与排障',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_platform_order` (`platform`,`platform_order_id`),
  KEY `idx_store_id_add_time` (`store_id`,`add_time`),
  KEY `idx_order_no` (`order_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='平台外卖订单映射表';

CREATE TABLE IF NOT EXISTS `eb_catering_platform_product` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '平台标识',
  `product_id` int NOT NULL DEFAULT '0' COMMENT '本系统商品ID eb_product_center.id',
  `sku_unique` varchar(32) NOT NULL DEFAULT '' COMMENT '本系统SKU唯一值',
  `platform_goods_id` varchar(64) NOT NULL DEFAULT '' COMMENT '平台商品ID',
  `platform_sku_id` varchar(64) NOT NULL DEFAULT '' COMMENT '平台规格ID',
  `sync_status` varchar(32) NOT NULL DEFAULT 'idle' COMMENT '同步状态: idle/pending/failed',
  `sync_time` int NOT NULL DEFAULT '0' COMMENT '最近一次库存价格同步时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_platform_goods_sku` (`platform`,`platform_goods_id`,`platform_sku_id`),
  KEY `idx_product_sku` (`product_id`,`sku_unique`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='平台商品SKU映射表';

CREATE TABLE IF NOT EXISTS `eb_catering_voucher_redeem` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `platform` varchar(32) NOT NULL DEFAULT '' COMMENT '发券平台: douyin/taobao/dianping',
  `voucher_code` varchar(64) NOT NULL DEFAULT '' COMMENT '券码或核销码',
  `voucher_title` varchar(128) NOT NULL DEFAULT '' COMMENT '券名称',
  `face_value` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '券面值',
  `deduct_value` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '本单实际抵扣金额',
  `order_no` varchar(32) NOT NULL DEFAULT '' COMMENT '关联订单号，空=仅核销未挂单',
  `state` varchar(32) NOT NULL DEFAULT 'redeemed' COMMENT '状态: redeemed/reversed/settled/disputed',
  `settle_time` int NOT NULL DEFAULT '0' COMMENT '平台结算时间',
  `operator_id` int NOT NULL DEFAULT '0' COMMENT '核销员工ID',
  `raw` json DEFAULT NULL COMMENT '平台核销回执快照',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_platform_code` (`platform`,`voucher_code`),
  KEY `idx_store_id_add_time` (`store_id`,`add_time`),
  KEY `idx_order_no` (`order_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='团购券核销流水表';

CREATE TABLE IF NOT EXISTS `eb_catering_speaker` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `device_sn` varchar(64) NOT NULL DEFAULT '' COMMENT '设备序列号',
  `driver` varchar(32) NOT NULL DEFAULT 'cloud_speaker' COMMENT '接入方式: cloud_speaker 云喇叭/usb_hid USB音箱/system_tts 端内播报',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '设备名称',
  `volume` int NOT NULL DEFAULT '80' COMMENT '音量 0-100',
  `status` varchar(32) NOT NULL DEFAULT 'online' COMMENT '状态: online/offline/disabled',
  `last_active` int NOT NULL DEFAULT '0' COMMENT '最后心跳时间',
  `is_del` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否删除',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_device_sn` (`device_sn`),
  KEY `idx_store_id_status` (`store_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='收款音响设备表';

CREATE TABLE IF NOT EXISTS `eb_catering_announce` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `type` varchar(32) NOT NULL DEFAULT '' COMMENT '播报类型: payment 收款/new_delivery 外卖新单/print_alert 打印告警/call 叫号',
  `content` varchar(255) NOT NULL DEFAULT '' COMMENT '播报文本',
  `ref_no` varchar(32) NOT NULL DEFAULT '' COMMENT '关联单号',
  `speaker_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '目标音响，0=门店全部',
  `state` varchar(32) NOT NULL DEFAULT 'pending' COMMENT '状态: pending/sent/played/failed',
  `attempts` int NOT NULL DEFAULT '0' COMMENT '重试次数',
  `next_time` int NOT NULL DEFAULT '0' COMMENT '下次重试时间',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_store_state` (`store_id`,`state`),
  KEY `idx_ref_no` (`ref_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='播报任务表（只追加）';

CREATE TABLE IF NOT EXISTS `eb_catering_dashboard_stat` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `store_id` int NOT NULL DEFAULT '0' COMMENT '门店ID',
  `biz_date` varchar(10) NOT NULL DEFAULT '' COMMENT '营业日 YYYY-MM-DD',
  `hour` int NOT NULL DEFAULT '-1' COMMENT '小时粒度 0-23，-1 为全天',
  `metrics` json DEFAULT NULL COMMENT '指标快照：营收分渠道、单量、客单价、退款、翻台、外卖单量、核销额',
  `add_time` int NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_date_hour` (`store_id`,`biz_date`,`hour`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='数据面板聚合快照表';
