<?php
declare(strict_types=1);

/**
 * 餐饮顾客端、平台回调与设备路由
 * 路由前缀：/api/catering/
 */

use think\facade\Route;
use app\http\middleware\AllowOriginMiddleware;
use app\api\middleware\AuthTokenMiddleware;
use modules\product\catering\controller\user\UserController;
use modules\product\catering\controller\staff\StaffController;
use modules\product\catering\controller\platform\NotifyController;
use modules\product\catering\controller\device\DeviceController;

Route::group('catering', function () {
    // 顾客点餐
    Route::get('scan', [UserController::class, 'scan'])->option(['real_name' => '解析桌码']);
    Route::get('menu', [UserController::class, 'menu'])->option(['real_name' => '点餐菜单']);
    Route::get('diy_home', [UserController::class, 'diyHome'])->option(['real_name' => '点餐首页DIY装修数据']);
    Route::post('orders', [UserController::class, 'createOrder'])->option(['real_name' => '下单']);
    Route::get('orders/:order_no', [UserController::class, 'detail'])->option(['real_name' => '订单详情']);
    Route::post('orders/:order_no/cancel', [UserController::class, 'cancel'])->option(['real_name' => '取消订单']);

    // 商家小程序管店（用户令牌 + 门店员工绑定）
    Route::group('staff', function () {
        Route::get('orders', [StaffController::class, 'orders'])->option(['real_name' => '门店订单']);
        Route::post('orders/:order_no/accept', [StaffController::class, 'accept'])->option(['real_name' => '接单']);
        Route::post('orders/:order_no/reject', [StaffController::class, 'reject'])->option(['real_name' => '拒单']);
        Route::post('orders/:order_no/ready', [StaffController::class, 'ready'])->option(['real_name' => '出餐']);
        Route::post('orders/:order_no/void_item', [StaffController::class, 'voidItem'])->option(['real_name' => '退菜']);
        Route::post('orders/:order_no/refunds', [StaffController::class, 'refund'])->option(['real_name' => '退款']);
        Route::get('tables', [StaffController::class, 'tables'])->option(['real_name' => '桌台状态']);
        Route::get('today', [StaffController::class, 'today'])->option(['real_name' => '今日营收']);
        Route::post('soldout', [StaffController::class, 'setSoldout'])->option(['real_name' => '快速估清']);
    })->middleware(AuthTokenMiddleware::class);

    // 平台回调（验签在控制器内，方案 8.3）
    Route::post('platform/:platform/notify', [NotifyController::class, 'notify'])->option(['real_name' => '平台回调入口']);

    // 收款音响/打印代理设备接口（设备序列号 + 注册密钥）
    Route::post('device/heartbeat', [DeviceController::class, 'heartbeat'])->option(['real_name' => '设备心跳']);
    Route::get('device/announces', [DeviceController::class, 'announces'])->option(['real_name' => '拉取播报']);
    Route::post('device/announces/:id/played', [DeviceController::class, 'played'])->option(['real_name' => '播报完成']);
    Route::post('device/print_jobs/lease', [DeviceController::class, 'leasePrintJobs'])->option(['real_name' => '领取打印任务']);
    Route::post('device/print_jobs/:id/ack', [DeviceController::class, 'ackPrintJob'])->option(['real_name' => '打印回报']);
})->middleware(AllowOriginMiddleware::class);
