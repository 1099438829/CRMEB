<?php
/**
 * 餐饮事件监听器注册
 * 事件名与 app 层 event() 触发保持一致
 */
return [
    'listen' => [
        /** 餐饮收款分笔支付成功（PayNotifyServices::paid 经事件转交，方案 C3） */
        'CateringPayPaid' => [
            \modules\product\catering\listener\CateringPayPaidListener::class,
        ],
    ],
];
