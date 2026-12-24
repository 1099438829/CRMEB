<?php
declare(strict_types=1);

namespace modules\product\catering\controller\user;

use modules\product\catering\service\DishService;
use modules\product\catering\service\OrderService;
use think\facade\Db;
use think\Request;

/** 顾客点餐端（扫桌码） */
class UserController
{
    public function scan(Request $request)
    {
        $code = (string)$request->get('code', '');
        // 桌码格式：store_id-table_id-qr_version（签名在网关侧校验，版本不符即失效，方案 R13）
        $parts = explode('-', $code);
        if (count($parts) !== 3) {
            throw new \think\Exception('桌码无效');
        }
        [$storeId, $tableId, $qrVersion] = [(int)$parts[0], (int)$parts[1], (int)$parts[2]];
        $table = Db::name('catering_table')->where('id', $tableId)->where('store_id', $storeId)
            ->where('is_del', 0)->find();
        if (!$table || (int)$table['qr_version'] !== $qrVersion) {
            throw new \think\Exception('桌码已失效，请联系服务员');
        }
        $session = null;
        if ((int)$table['session_id'] > 0) {
            $session = Db::name('catering_session')->find((int)$table['session_id']);
        }
        return app('json')->success(['table' => $table, 'session' => $session]);
    }

    public function menu(DishService $service, Request $request)
    {
        return app('json')->success($service->menu((int)$request->get('store_id')));
    }

    public function createOrder(OrderService $service, Request $request)
    {
        $params = $request->postMore([['store_id', 0], ['order_type', 'dine_in'], ['session_id', 0], ['uid', 0], ['items', []], ['table_no', '']]);
        $params['source'] = 'mini';
        return app('json')->success(['order_no' => $service->create($params)]);
    }

    public function detail(OrderService $service, string $order_no)
    {
        return app('json')->success($service->detail($order_no));
    }

    /** 点餐首页 DIY 装修数据（联动商城 eb_diy 基础设施，模板与渲染独立） */
    public function diyHome(\modules\product\catering\service\DiyHomeService $service)
    {
        return app('json')->success($service->home());
    }

    public function cancel(OrderService $service, string $order_no)
    {
        $service->cancel($order_no, '用户取消');
        return app('json')->success();
    }
}
