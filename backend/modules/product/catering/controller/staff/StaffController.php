<?php
declare(strict_types=1);

namespace modules\product\catering\controller\staff;

use modules\product\catering\service\DashboardService;
use modules\product\catering\service\DishService;
use modules\product\catering\service\OrderService;
use modules\product\catering\service\RefundService;
use modules\product\catering\service\TableService;
use think\facade\Db;
use think\Request;

/**
 * 商家小程序管店（方案 4.4）：接单、改单、退款、看桌台、今日营收、快速估清
 * 认证：用户令牌 + 门店员工绑定（eb_catering_staff），复杂配置不在此端
 */
class StaffController
{
    /** @return array 员工绑定行 */
    private function staff(Request $request, array $roles = []): array
    {
        $uid = (int)$request->uid();
        $row = Db::name('catering_staff')->where('uid', $uid)
            ->where('status', 1)->where('is_del', 0)->find();
        if (!$row) {
            throw new \think\Exception('未绑定门店员工身份');
        }
        if ($roles && !in_array((string)$row['role'], $roles, true)) {
            throw new \think\Exception('当前角色无此权限');
        }
        return $row;
    }

    public function orders(Request $request, OrderService $service)
    {
        $staff = $this->staff($request);
        $status = (string)$request->get('status', '');
        return app('json')->success($service->lists((int)$staff['store_id'], $status, (int)$request->get('page', 1)));
    }

    public function accept(Request $request, OrderService $service, string $order_no)
    {
        $staff = $this->staff($request);
        $this->assertOrderStore($order_no, (int)$staff['store_id']);
        $service->accept($order_no, (int)$staff['admin_id']);
        return app('json')->success();
    }

    public function reject(Request $request, OrderService $service, string $order_no)
    {
        $staff = $this->staff($request);
        $this->assertOrderStore($order_no, (int)$staff['store_id']);
        $service->reject($order_no, (string)$request->post('reason', ''), (int)$staff['admin_id']);
        return app('json')->success();
    }

    public function ready(Request $request, OrderService $service, string $order_no)
    {
        $staff = $this->staff($request);
        $this->assertOrderStore($order_no, (int)$staff['store_id']);
        $service->ready($order_no);
        return app('json')->success();
    }

    public function voidItem(Request $request, OrderService $service, string $order_no)
    {
        $staff = $this->staff($request);
        $this->assertOrderStore($order_no, (int)$staff['store_id']);
        $service->voidItem($order_no, (int)$request->post('item_id'), (int)$request->post('num'),
            (string)$request->post('reason', ''), (int)$staff['admin_id']);
        return app('json')->success();
    }

    public function refund(Request $request, RefundService $service, string $order_no)
    {
        $staff = $this->staff($request, ['manager', 'admin']);
        $this->assertOrderStore($order_no, (int)$staff['store_id']);
        $service->refund($order_no, (string)$request->post('amount', '0.00'),
            (string)$request->post('reason', ''), (int)$staff['admin_id']);
        return app('json')->success();
    }

    public function tables(Request $request, TableService $service)
    {
        $staff = $this->staff($request);
        return app('json')->success($service->listTables((int)$staff['store_id']));
    }

    public function today(Request $request, DashboardService $service)
    {
        $staff = $this->staff($request);
        return app('json')->success($service->realtime((int)$staff['store_id']));
    }

    public function setSoldout(Request $request, DishService $service)
    {
        $staff = $this->staff($request);
        $service->setSoldout((int)$staff['store_id'], (int)$request->post('product_id'),
            (int)$request->post('remain_num', 0), (int)$staff['admin_id']);
        return app('json')->success();
    }

    private function assertOrderStore(string $orderNo, int $storeId): void
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->find();
        if (!$order || (int)$order['store_id'] !== $storeId) {
            throw new \think\Exception('订单不属于当前门店');
        }
    }
}
