<?php
declare(strict_types=1);

/**
 * 餐饮后台与 POS 路由
 * 路由前缀：/adminapi/catering/
 */

use think\facade\Route;
use app\adminapi\middleware\AdminAuthTokenMiddleware;
use app\http\middleware\AllowOriginMiddleware;
use modules\product\catering\middleware\StoreScopeMiddleware;
use modules\product\catering\controller\admin\DiyController;
use modules\product\catering\controller\admin\StoreController;
use modules\product\catering\controller\admin\DeviceController;
use modules\product\catering\controller\admin\PlatformController;
use modules\product\catering\controller\admin\ReportController;
use modules\product\catering\controller\pos\PosController;

Route::group('catering', function () {
    // 门店：区域、桌台、会话、菜品、估清
    Route::group(function () {
        Route::get('stores', [StoreController::class, 'stores'])->option(['real_name' => '餐饮门店列表']);
        Route::post('stores', [StoreController::class, 'saveStore'])->option(['real_name' => '保存门店餐饮设置']);
        Route::get('areas', [StoreController::class, 'areas'])->option(['real_name' => '区域列表']);
        Route::post('areas', [StoreController::class, 'saveArea'])->option(['real_name' => '保存区域']);
        Route::delete('areas/:id', [StoreController::class, 'deleteArea'])->option(['real_name' => '删除区域']);
        Route::get('tables', [StoreController::class, 'tables'])->option(['real_name' => '桌台列表']);
        Route::post('tables', [StoreController::class, 'saveTable'])->option(['real_name' => '保存桌台']);
        Route::delete('tables/:id', [StoreController::class, 'deleteTable'])->option(['real_name' => '删除桌台']);
        Route::post('tables/:id/qrcode', [StoreController::class, 'resetQrcode'])->option(['real_name' => '更换桌码']);
        Route::post('sessions', [StoreController::class, 'openSession'])->option(['real_name' => '开台']);
        Route::post('sessions/:id/transfer', [StoreController::class, 'transferSession'])->option(['real_name' => '换台']);
        Route::post('sessions/merge', [StoreController::class, 'mergeSession'])->option(['real_name' => '拼台']);
        Route::post('sessions/:id/close', [StoreController::class, 'closeSession'])->option(['real_name' => '清台']);
        Route::post('tables/:id/cleaned', [StoreController::class, 'cleaned'])->option(['real_name' => '清台完成']);
        Route::get('menu', [StoreController::class, 'menu'])->option(['real_name' => '菜单与估清']);
        Route::get('diy_home', [DiyController::class, 'detail'])->option(['real_name' => '点餐首页装修详情']);
        Route::post('diy_home', [DiyController::class, 'save'])->option(['real_name' => '保存点餐首页装修']);
        Route::post('diy_home/reset', [DiyController::class, 'reset'])->option(['real_name' => '恢复点餐首页默认装修']);
        Route::post('dishes/ext', [StoreController::class, 'saveDishExt'])->option(['real_name' => '菜品餐饮属性']);
        Route::post('option_groups', [StoreController::class, 'saveOptionGroup'])->option(['real_name' => '保存口味组']);
        Route::post('stations', [StoreController::class, 'saveStation'])->option(['real_name' => '保存档口']);
        Route::post('soldout', [StoreController::class, 'setSoldout'])->option(['real_name' => '估清设置']);
    })->middleware(AdminAuthTokenMiddleware::class);

    // 设备：打印机、收款音响、播报
    Route::group(function () {
        Route::get('printers', [DeviceController::class, 'printers'])->option(['real_name' => '打印机列表']);
        Route::post('printers', [DeviceController::class, 'savePrinter'])->option(['real_name' => '保存打印机']);
        Route::get('speakers', [DeviceController::class, 'speakers'])->option(['real_name' => '音响列表']);
        Route::post('speakers', [DeviceController::class, 'saveSpeaker'])->option(['real_name' => '保存音响']);
        Route::post('speakers/:id/test', [DeviceController::class, 'testSpeaker'])->option(['real_name' => '测试播报']);
        Route::get('announces', [DeviceController::class, 'announces'])->option(['real_name' => '播报记录']);
    })->middleware(AdminAuthTokenMiddleware::class);

    // 平台接入与团购核销
    Route::group(function () {
        Route::get('platform_shops', [PlatformController::class, 'shops'])->option(['real_name' => '平台门店绑定']);
        Route::post('platform_shops', [PlatformController::class, 'saveShop'])->option(['real_name' => '保存平台门店']);
        Route::post('platform_products/sync', [PlatformController::class, 'syncProducts'])->option(['real_name' => '平台商品同步']);
        Route::get('vouchers', [PlatformController::class, 'vouchers'])->option(['real_name' => '团购核销流水']);
        Route::post('vouchers/reverse', [PlatformController::class, 'reverseVoucher'])->option(['real_name' => '团购券冲正']);
    })->middleware(AdminAuthTokenMiddleware::class);

    // 报表与数据面板
    Route::group(function () {
        Route::get('dashboard', [ReportController::class, 'dashboard'])->option(['real_name' => '数据面板']);
        Route::get('shifts', [ReportController::class, 'shifts'])->option(['real_name' => '班次记录']);
    })->middleware(AdminAuthTokenMiddleware::class);

    // POS 收银台
    Route::group(function () {
        Route::get('pos/tables', [PosController::class, 'tables'])->option(['real_name' => 'POS桌台']);
        Route::get('pos/orders', [PosController::class, 'orders'])->option(['real_name' => 'POS订单列表']);
        Route::post('pos/orders', [PosController::class, 'createOrder'])->option(['real_name' => 'POS下单']);
        Route::post('pos/orders/:order_no/rounds', [PosController::class, 'addRound'])->option(['real_name' => '加菜']);
        Route::post('pos/orders/:order_no/void_item', [PosController::class, 'voidItem'])->option(['real_name' => '退菜']);
        Route::post('pos/orders/:order_no/accept', [PosController::class, 'acceptOrder'])->option(['real_name' => '接单']);
        Route::post('pos/orders/:order_no/ready', [PosController::class, 'readyOrder'])->option(['real_name' => '出餐']);
        Route::post('pos/orders/:order_no/checkout', [PosController::class, 'checkout'])->option(['real_name' => '进入结账']);
        Route::post('pos/orders/:order_no/payments', [PosController::class, 'pay'])->option(['real_name' => '发起收款']);
        Route::get('pos/payments/:payment_no', [PosController::class, 'paymentResult'])->option(['real_name' => '收款结果']);
        Route::post('pos/payments/:payment_no/close', [PosController::class, 'closePayment'])->option(['real_name' => '撤销分笔']);
        Route::post('pos/orders/:order_no/refunds', [PosController::class, 'refund'])->option(['real_name' => '退款']);
        Route::get('pos/print_jobs', [PosController::class, 'printJobs'])->option(['real_name' => '打印异常']);
        Route::post('pos/print_jobs/:id/retry', [PosController::class, 'retryPrint'])->option(['real_name' => '打印重试']);
        Route::post('pos/orders/:order_no/reprint', [PosController::class, 'reprint'])->option(['real_name' => '补打小票']);
        Route::post('pos/shifts/open', [PosController::class, 'openShift'])->option(['real_name' => '开班']);
        Route::get('pos/shifts/current', [PosController::class, 'currentShift'])->option(['real_name' => '当前班次']);
        Route::post('pos/shifts/close', [PosController::class, 'closeShift'])->option(['real_name' => '交班']);
        Route::post('pos/vouchers/query', [PosController::class, 'queryVoucher'])->option(['real_name' => '团购查券']);
        Route::post('pos/vouchers/redeem', [PosController::class, 'redeemVoucher'])->option(['real_name' => '团购核销']);
        Route::post('pos/orders/:order_no/split', [PosController::class, 'splitOrder'])->option(['real_name' => '部分结算拆单']);
        Route::post('pos/orders/:order_no/unsplit', [PosController::class, 'unsplitOrder'])->option(['real_name' => '撤销拆单']);
        Route::post('pos/orders/:order_no/hold', [PosController::class, 'holdOrder'])->option(['real_name' => '挂单']);
        Route::post('pos/orders/:order_no/resume', [PosController::class, 'resumeOrder'])->option(['real_name' => '取单']);
        Route::delete('pos/orders/:order_no/checkout', [PosController::class, 'cancelCheckout'])->option(['real_name' => '取消结账']);
        Route::post('pos/staff/verify_pin', [PosController::class, 'verifyPin'])->option(['real_name' => '授权码校验']);
    })->middleware(AdminAuthTokenMiddleware::class)->middleware(StoreScopeMiddleware::class);
})->middleware(AllowOriginMiddleware::class);
