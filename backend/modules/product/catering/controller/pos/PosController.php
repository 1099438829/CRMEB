<?php
declare(strict_types=1);

namespace modules\product\catering\controller\pos;

use app\adminapi\controller\AuthController;
use modules\product\catering\service\BillService;
use modules\product\catering\service\DashboardService;
use modules\product\catering\service\DishService;
use modules\product\catering\service\OrderService;
use modules\product\catering\service\PaymentService;
use modules\product\catering\service\PrintService;
use modules\product\catering\service\RefundService;
use modules\product\catering\service\ShiftService;
use modules\product\catering\service\TableService;
use modules\product\catering\service\VoucherService;
use think\facade\Db;

/**
 * POS 收银台控制器
 */
class PosController extends AuthController
{
    public function tables(TableService $service)
    {
        $storeId = (int)$this->request->get('store_id');
        return app('json')->success($service->listTables($storeId));
    }

    /** 订单列表（挂单/外卖/状态筛选，POS 工作台轮询用） */
    public function orders(OrderService $service)
    {
        $storeId = (int)$this->request->get('store_id');
        $status = (string)$this->request->get('status', '');
        $source = (string)$this->request->get('source', '');
        $page = (int)$this->request->get('page', 1);
        $list = $service->lists($storeId, $status, $page);
        if ($source !== '' && isset($list['list']) && is_array($list['list'])) {
            $list['list'] = array_values(array_filter($list['list'], fn($row) => (string)($row['source'] ?? '') === $source));
            $list['data'] = $list['list'];
            $list['count'] = count($list['list']);
        }
        return app('json')->success($list);
    }

    public function createOrder(OrderService $service)
    {
        $params = $this->request->postMore([
            ['store_id', 0], ['order_type', 'dine_in'], ['session_id', 0], ['uid', 0],
            ['items', []], ['held', 0], ['table_no', ''], ['people_num', 0], ['terminal_id', 0], ['allow_empty', 0],
        ]);
        $params['source'] = 'pos';
        $params['operator_id'] = (int)$this->request->adminId;
        return app('json')->success(['order_no' => $service->create($params)]);
    }

    public function addRound(OrderService $service, string $order_no)
    {
        $items = (array)$this->request->post('items', []);
        return app('json')->success($service->addRound($order_no, $items, (int)$this->request->adminId));
    }

    public function voidItem(OrderService $service, string $order_no)
    {
        $itemId = (int)$this->request->post('item_id');
        $num = (int)$this->request->post('num');
        $reason = (string)$this->request->post('reason', '');
        $service->voidItem($order_no, $itemId, $num, $reason, (int)$this->request->adminId);
        return app('json')->success();
    }

    public function acceptOrder(OrderService $service, string $order_no)
    {
        $service->accept($order_no, (int)$this->request->adminId);
        return app('json')->success();
    }

    public function readyOrder(OrderService $service, string $order_no)
    {
        $service->ready($order_no);
        return app('json')->success();
    }

    public function checkout(PaymentService $service, string $order_no)
    {
        $couponPrice = (string)$this->request->post('coupon_price', '0.00');
        return app('json')->success($service->checkout($order_no, $couponPrice));
    }

    public function pay(PaymentService $service, string $order_no)
    {
        $params = $this->request->postMore([
            ['channel', 'cash'], ['amount', '0.00'], ['tendered', ''], ['idem_key', ''],
            ['auth_code', ''], ['voucher_id', 0], ['trade_no', ''], ['terminal_id', 0],
        ]);
        if ($params['tendered'] === '') {
            $params['tendered'] = $params['amount'];
        }
        return app('json')->success($service->pay($order_no, $params, (int)$this->request->adminId));
    }

    public function paymentResult(PaymentService $service, string $payment_no)
    {
        return app('json')->success($service->paymentResult($payment_no));
    }

    public function closePayment(PaymentService $service, string $payment_no)
    {
        $service->close($payment_no, (int)$this->request->adminId);
        return app('json')->success();
    }

    public function refund(RefundService $service, string $order_no)
    {
        $amount = (string)$this->request->post('amount', '0.00');
        $reason = (string)$this->request->post('reason', '');
        return app('json')->success($service->refund($order_no, $amount, $reason, (int)$this->request->adminId));
    }

    public function printJobs(PrintService $service)
    {
        $storeId = (int)$this->request->get('store_id');
        return app('json')->success($service->listAbnormal($storeId));
    }

    public function retryPrint(string $id)
    {
        Db::name('catering_print_job')->where('id', (int)$id)->where('status', 'in', ['failed', 'uncertain'])
            ->update(['status' => 'pending', 'next_time' => time(), 'update_time' => time()]);
        return app('json')->success();
    }

    public function reprint(PrintService $service, string $order_no)
    {
        $type = (string)$this->request->post('ticket_type', 'checkout');
        $service->enqueueByOrder($order_no, $type, ['reprint' => true], (int)$this->request->adminId);
        return app('json')->success();
    }

    public function openShift(ShiftService $service)
    {
        $storeId = (int)$this->request->post('store_id');
        $terminalId = (int)$this->request->post('terminal_id', 0);
        $openingCash = (string)$this->request->post('opening_cash', '0.00');
        return app('json')->success($service->open($storeId, (int)$this->request->adminId, $terminalId, $openingCash));
    }

    public function currentShift(ShiftService $service)
    {
        return app('json')->success($service->current((int)$this->request->get('store_id')));
    }

    public function closeShift(ShiftService $service)
    {
        $storeId = (int)$this->request->post('store_id');
        $shiftId = (int)$this->request->post('shift_id');
        $countedCash = (string)$this->request->post('counted_cash', '0.00');
        $remark = (string)$this->request->post('remark', '');
        return app('json')->success($service->close($storeId, $shiftId, $countedCash, (int)$this->request->adminId, $remark));
    }

    public function queryVoucher(VoucherService $service)
    {
        $platform = (string)$this->request->post('platform');
        $code = (string)$this->request->post('code');
        return app('json')->success($service->query($platform, $code));
    }

    public function redeemVoucher(VoucherService $service)
    {
        $storeId = (int)$this->request->post('store_id');
        $platform = (string)$this->request->post('platform');
        $code = (string)$this->request->post('code');
        $orderNo = (string)$this->request->post('order_no', '');
        $faceValue = (string)$this->request->post('face_value', '0.00');
        $title = (string)$this->request->post('title', '');
        $planItems = (array)$this->request->post('plan_items', []);
        return app('json')->success($service->redeem($storeId, $platform, $code, $orderNo, (int)$this->request->adminId, $faceValue, $title, $planItems));
    }

    public function splitOrder(OrderService $service, string $order_no)
    {
        $moves = (array)$this->request->post('moves', []);
        return app('json')->success(['order_no' => $service->split($order_no, $moves, (int)$this->request->adminId)]);
    }

    public function unsplitOrder(OrderService $service, string $order_no)
    {
        $service->unsplit($order_no, (int)$this->request->adminId);
        return app('json')->success();
    }

    public function holdOrder(OrderService $service, string $order_no)
    {
        $service->hold($order_no);
        return app('json')->success();
    }

    public function resumeOrder(OrderService $service, string $order_no)
    {
        $service->resume($order_no, (int)$this->request->adminId);
        return app('json')->success();
    }

    public function cancelCheckout(PaymentService $service, string $order_no)
    {
        $service->cancelCheckout($order_no);
        return app('json')->success();
    }

    public function verifyPin(\modules\product\catering\service\AuditService $service)
    {
        $storeId = (int)$this->request->post('store_id');
        $pin = (string)$this->request->post('pin', '');
        return app('json')->success(['approver_staff_id' => $service->verifyPin($storeId, $pin)]);
    }
}
