<?php
// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace modules\product\catering;

use app\services\pay\PayRecordServices;
use crmeb\crontab\CrontabTaskRegistry;
use crmeb\trade\order\type\OrderTypeRegistry;
use crmeb\trade\product\ProductTypeRegistry;
use modules\product\catering\dao\PaymentDao;
use modules\product\catering\crontab\CateringAnnounceScanTask;
use modules\product\catering\crontab\CateringDashboardTask;
use modules\product\catering\crontab\CateringPlatformPollTask;
use modules\product\catering\crontab\CateringPrintScanTask;
use modules\product\catering\handler\CateringOrderAdapter;
use think\App as ThinkApp;

/**
 * 餐饮业务插件入口
 * 注册产品类型 Handler、订单流转适配器、售后规则与定时任务
 */
class App
{
    public static function register(ThinkApp $app): void
    {
        // 订单级产品类型：履约走 Handler::fulfillOrder，商品本身仍是 normal
        $app->make(ProductTypeRegistry::class)->register('catering', Handler::class);

        // 订单中台 source_type=catering_order 的状态推导与按钮
        OrderTypeRegistry::register('catering_order', CateringOrderAdapter::class);

        // 支付业务源注册（方案 C3）：收款分笔以 payment_no 为合同单号
        PayRecordServices::registerSource('catering_payment', PaymentDao::class, 'payment_no');

        // 售后规则走 BaseProductTypeHandler 默认（整单/部分退款允许），退菜单由 RefundService 打印

        $crontab = $app->make(CrontabTaskRegistry::class);
        $crontab->register('cateringPrintScan', CateringPrintScanTask::class);
        $crontab->register('cateringAnnounceScan', CateringAnnounceScanTask::class);
        $crontab->register('cateringPlatformPoll', CateringPlatformPollTask::class);
        $crontab->register('cateringDashboard', CateringDashboardTask::class);
    }

    public static function boot(ThinkApp $app): void
    {
        $eventFile = __DIR__ . '/event.php';
        if (is_file($eventFile)) {
            $event = include $eventFile;
            if (is_array($event)) {
                $app->loadEvent($event);
            }
        }
    }
}
