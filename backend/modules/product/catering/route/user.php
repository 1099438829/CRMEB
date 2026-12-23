<?php
declare(strict_types=1);

/**
 * 餐饮顾客端、平台回调与设备路由
 * 路由前缀：/api/catering/
 */

use think\facade\Route;
use app\http\middleware\AllowOriginMiddleware;
use modules\product\catering\controller\user\UserController;
use modules\product\catering\controller\platform\NotifyController;
use modules\product\catering\controller\device\DeviceController;

Route::group('catering', function () {
    // 顾客点餐
    Route::get('scan', [UserController::class, 'scan'])->option(['real_name' => '解析桌码']);
    Route::get('menu', [UserController::class, 'menu'])->option(['real_name' => '点餐菜单']);
    Route::post('orders', [UserController::class, 'createOrder'])->option(['real_name' => '下单']);
    Route::get('orders/:order_no', [UserController::class, 'detail'])->option(['real_name' => '订单详情']);
    Route::post('orders/:order_no/cancel', [UserController::class, 'cancel'])->option(['real_name' => '取消订单']);

    // 平台回调（验签在控制器内，方案 8.3）
    Route::post('platform/:platform/notify', [NotifyController::class, 'notify'])->option(['real_name' => '平台回调入口']);

    // 收款音响/打印代理设备接口（设备序列号 + 注册密钥）
    Route::post('device/heartbeat', [DeviceController::class, 'heartbeat'])->option(['real_name' => '设备心跳']);
    Route::get('device/announces', [DeviceController::class, 'announces'])->option(['real_name' => '拉取播报']);
    Route::post('device/announces/:id/played', [DeviceController::class, 'played'])->option(['real_name' => '播报完成']);
    Route::post('device/print_jobs/lease', [DeviceController::class, 'leasePrintJobs'])->option(['real_name' => '领取打印任务']);
    Route::post('device/print_jobs/:id/ack', [DeviceController::class, 'ackPrintJob'])->option(['real_name' => '打印回报']);
})->middleware(AllowOriginMiddleware::class);
