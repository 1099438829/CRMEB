<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use app\services\order\OrderCenterServices;
use think\facade\Db;

/**
 * 订单服务（方案 3.x / 5.1）
 * 下单/加菜一轮、退菜、接单、出餐、完成、取消；与订单中台 eb_order_center 同事务写入
 */
class OrderService
{
    public function __construct(
        private EventService $event,
        private BillService $bill,
        private DishService $dish,
        private PrintService $print,
        private AnnounceService $announce,
    ) {
    }

    /**
     * 下单（堂食一轮/自提/外卖）
     * @param array $params store_id, order_type, session_id, uid, items[{product_id,sku_unique,num,options,note}], source, held, table_no, people_num
     * @return string order_no
     */
    public function create(array $params): string
    {
        $storeId = (int)($params['store_id'] ?? 0);
        $orderType = (string)($params['order_type'] ?? 'dine_in');
        if (!in_array($orderType, ['dine_in', 'takeaway', 'delivery'], true)) {
            throw new \think\Exception('订单类型不合法');
        }
        $items = (array)($params['items'] ?? []);
        // allow_empty：POS 开台/挂单允许先建空单再点菜
        if (!$items && empty($params['allow_empty'])) {
            throw new \think\Exception('请选择菜品');
        }
        Db::startTrans();
        try {
            $now = time();
            $orderNo = $this->event->nextOrderNo($storeId);
            $lines = $this->bill->buildLines($storeId, $items, (int)($params['uid'] ?? 0));
            $total = $this->bill->sumLines($lines);

            // 扣 SKU 库存与估清（条件更新防超卖）
            foreach ($lines as $line) {
                if (!$this->dish->decSoldout($storeId, (int)$line['product_id'], (int)$line['num'])) {
                    throw new \think\Exception($line['store_name'] . ' 已估清');
                }
                $handler = app(\crmeb\trade\product\ProductTypeRegistry::class)->get('catering');
                if (!$handler->decStock((int)$line['product_id'], (string)$line['sku_unique'], (int)$line['num'])) {
                    throw new \think\Exception($line['store_name'] . ' 库存不足');
                }
            }

            $payStatus0 = in_array($orderType, ['takeaway', 'delivery'], true) ? 'pending_payment' : 'processing';
            Db::name('catering_order')->insert([
                'order_no'      => $orderNo,
                'store_id'      => $storeId,
                'session_id'    => (int)($params['session_id'] ?? 0),
                'table_no'      => (string)($params['table_no'] ?? ''),
                'order_type'    => $orderType,
                'status'        => (string)($params['held'] ?? 0) === '1' ? 'held' : $payStatus0,
                'source'        => (string)($params['source'] ?? 'pos'),
                'business_date' => (int)date('Ymd'),
                'pickup_no'     => $orderType === 'takeaway' ? $this->event->nextPickupNo($storeId) : '',
                'round_count'   => 1,
                'paid_amount'   => '0.00',
                'held'          => (int)($params['held'] ?? 0),
                'terminal_id'   => (int)($params['terminal_id'] ?? 0),
                'cashier_id'    => (int)($params['operator_id'] ?? 0),
                'add_time'      => $now,
                'update_time'   => $now,
            ]);

            $this->insertItems($orderNo, $storeId, $lines, 1, (string)($params['source'] ?? 'pos'), (int)($params['operator_id'] ?? 0));

            // 订单中台主表（C1：order_type 透传）+ 明细快照
            $centerItems = $this->buildCenterItems($orderNo);
            app(OrderCenterServices::class)->createRecord([
                'order_no'      => $orderNo,
                'source_type'   => 'catering_order',
                'source_id'     => (int)Db::name('catering_order')->where('order_no', $orderNo)->value('id'),
                'order_type'    => $orderType,
                'uid'           => (int)($params['uid'] ?? 0),
                'order_category' => 0,
                'product_type'  => 'catering',
                'status_code'   => $orderType === 'dine_in' ? 'processing' : 'pending_payment',
                'pay_status'    => 0,
                'total_price'   => $total['total_price'],
                'pay_price'     => $total['pay_price'],
                'pay_postage'   => '0.00',
                'pay_type'      => 'catering',
                'store_id'      => $storeId,
                'shipping_type' => 2,
                'verify_code'   => $orderType === 'takeaway' ? (string)Db::name('catering_order')->where('order_no', $orderNo)->value('pickup_no') : '',
                'title'         => $lines[0]['store_name'] ?? '餐饮订单',
                'image'         => $lines[0]['image'] ?? '',
                'total_num'     => array_sum(array_map(static fn($l) => (int)$l['num'], $lines)),
                'extra_info'    => ['items' => $centerItems, 'contact' => (array)($params['contact'] ?? [])],
            ]);

            if (!(int)($params['held'] ?? 0)) {
                $this->print->enqueueByOrder($orderNo, 'kitchen', []);
                if ($orderType === 'delivery') {
                    $this->announce->enqueue('new_delivery', '外卖新订单', $orderNo, $storeId);
                    $this->print->enqueueByOrder($orderNo, 'delivery', []);
                }
            }
            $this->event->emit($storeId, 'order.created', ['order_no' => $orderNo, 'order_type' => $orderType]);
            Db::commit();
            return $orderNo;
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 加菜一轮：追加菜品行并重写中台明细快照 */
    public function addRound(string $orderNo, array $items, int $operatorId): array
    {
        Db::startTrans();
        try {
            $order = $this->lock($orderNo);
            if (!in_array((string)$order['status'], ['processing', 'held'], true)) {
                throw new \think\Exception('订单当前状态不能加菜');
            }
            $lines = $this->bill->buildLines((int)$order['store_id'], $items, 0);
            foreach ($lines as $line) {
                if (!$this->dish->decSoldout((int)$order['store_id'], (int)$line['product_id'], (int)$line['num'])) {
                    throw new \think\Exception($line['store_name'] . ' 已估清');
                }
                app(\crmeb\trade\product\ProductTypeRegistry::class)->get('catering')
                    ->decStock((int)$line['product_id'], (string)$line['sku_unique'], (int)$line['num']);
            }
            $round = (int)$order['round_count'] + 1;
            $this->insertItems($orderNo, (int)$order['store_id'], $lines, $round, 'pos', $operatorId);
            Db::name('catering_order')->where('order_no', $orderNo)->update([
                'round_count' => $round, 'update_time' => time(),
            ]);
            $this->rewriteCenterItems($orderNo);
            $this->print->enqueueByOrder($orderNo, 'kitchen', ['round' => $round]);
            $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'round' => $round]);
            Db::commit();
            return ['order_no' => $orderNo, 'round' => $round];
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 退菜（未出品全退、已出品需授权由控制器管） */
    public function voidItem(string $orderNo, int $itemId, int $num, string $reason, int $operatorId): void
    {
        Db::startTrans();
        try {
            $order = $this->lock($orderNo);
            $item = Db::name('catering_order_item')->where('id', $itemId)
                ->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
            if (!$item) {
                throw new \think\Exception('菜品行不存在');
            }
            $refundable = (int)Db::name('order_item')->where('id', (int)$item['item_id'])->value('cart_num') ?: 0;
            $voided = (int)$item['voided_num'] + $num;
            if ($voided > $refundable) {
                throw new \think\Exception('退菜数量超过可退数量');
            }
            Db::name('catering_order_item')->where('id', $itemId)->update([
                'voided_num' => $voided, 'void_reason' => $reason, 'operator_id' => $operatorId, 'update_time' => time(),
            ]);
            // 回补库存与估清
            $pid = (int)Db::name('order_item')->where('id', (int)$item['item_id'])->value('product_id');
            app(\crmeb\trade\product\ProductTypeRegistry::class)->get('catering')
                ->incStock($pid, (string)$item['sku_unique'], $num);
            $this->dish->incSoldout((int)$order['store_id'], $pid, $num);
            $this->rewriteCenterItems($orderNo);
            $this->print->enqueueByOrder($orderNo, 'void', ['item_id' => $itemId, 'num' => $num, 'reason' => $reason]);
            $this->event->emit((int)$order['store_id'], 'item.status', ['order_no' => $orderNo, 'item_id' => $itemId, 'voided' => $voided]);
            app(AuditService::class)->log((int)$order['store_id'], 'void_item', 'order', $orderNo,
                ['item_id' => $itemId, 'num' => $num, 'reason' => $reason], $operatorId);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 接单（外卖/自提）：自动接单与手动共用 */
    public function accept(string $orderNo, int $operatorId, bool $auto = false): void
    {
        $order = $this->lock($orderNo);
        if ((string)$order['status'] !== 'pending_payment' && (string)$order['status'] !== 'held') {
            // 先付后吃的外卖单在支付后进入 processing 待接单
            if ((string)$order['status'] !== 'processing') {
                throw new \think\Exception('订单当前状态不能接单');
            }
        }
        Db::name('catering_order')->where('order_no', $orderNo)->update([
            'status' => 'processing', 'accept_time' => time(), 'update_time' => time(),
        ]);
        $this->print->enqueueByOrder($orderNo, 'kitchen', ['auto' => $auto]);
        $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'accept']);
    }

    public function reject(string $orderNo, string $reason, int $operatorId): void
    {
        $order = $this->lock($orderNo);
        Db::name('catering_order')->where('order_no', $orderNo)->update([
            'status' => 'canceled', 'update_time' => time(),
        ]);
        // 回补库存
        $this->restoreItems($orderNo, (int)$order['store_id']);
        $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'reject', 'reason' => $reason]);
    }

    /** 出餐 */
    public function ready(string $orderNo): void
    {
        $order = $this->lock($orderNo);
        Db::name('catering_order')->where('order_no', $orderNo)->update([
            'status' => 'ready', 'ready_time' => time(), 'update_time' => time(),
        ]);
        $this->announce->enqueue('call', '取餐提醒', $orderNo, (int)$order['store_id']);
        $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'ready']);
    }

    /** 完成（自提取餐/外卖平台回传完成/堂食结账后） */
    public function finish(string $orderNo, int $operatorId = 0): void
    {
        $order = $this->lock($orderNo);
        Db::name('catering_order')->where('order_no', $orderNo)->update([
            'status' => 'finished', 'finish_time' => time(), 'update_time' => time(),
        ]);
        $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'finish']);
    }

    /** 取消未支付订单（超时取消任务共用） */
    public function cancel(string $orderNo, string $reason = '', int $operatorId = 0): void
    {
        $order = $this->lock($orderNo);
        if (bccomp((string)$order['paid_amount'], '0', 2) > 0) {
            throw new \think.Exception('订单已有收款，请先退款');
        }
        Db::name('catering_order')->where('order_no', $orderNo)->update([
            'status' => 'canceled', 'update_time' => time(),
        ]);
        $this->restoreItems($orderNo, (int)$order['store_id']);
        $center = Db::name('order_center')->where('order_no', $orderNo)->find();
        if ($center && (string)$center['status_code'] === 'pending_payment') {
            app(OrderCenterServices::class)->syncStatus($orderNo, 'canceled', []);
        }
        $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'cancel', 'reason' => $reason]);
    }

    /** 挂单（不打印，取单后再出后厨单，方案 6.5） */
    public function hold(string $orderNo): void
    {
        $order = $this->lock($orderNo);
        if (!in_array((string)$order['status'], ['processing', 'held'], true)) {
            throw new \think\Exception('订单当前状态不能挂单');
        }
        Db::name('catering_order')->where('order_no', $orderNo)->update([
            'held' => 1, 'status' => 'held', 'update_time' => time(),
        ]);
        $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'hold']);
    }

    /** 取单 */
    public function resume(string $orderNo, int $operatorId): void
    {
        $order = $this->lock($orderNo);
        if ((string)$order['status'] !== 'held') {
            throw new \think\Exception('订单不在挂单状态');
        }
        Db::name('catering_order')->where('order_no', $orderNo)->update([
            'held' => 0, 'status' => 'processing', 'update_time' => time(),
        ]);
        $this->print->enqueueByOrder($orderNo, 'kitchen', ['resumed' => true]);
        $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'resume']);
    }

    /**
     * 部分结算拆单（方案 4.2）：把选中菜品行（可含拆分数量）移到新订单单独结清
     * 不重复打印、不动库存
     * @param array $moves [catering_order_item_id => qty]
     * @return string 新订单号
     */
    public function split(string $orderNo, array $moves, int $operatorId): string
    {
        if (!$moves) {
            throw new \think\Exception('请选择要拆分的菜品');
        }
        Db::startTrans();
        try {
            $order = $this->lock($orderNo);
            $center = Db::name('order_center')->where('order_no', $orderNo)->find();
            if (!$center) {
                throw new \think\Exception('订单中台记录不存在');
            }
            $newOrderNo = $this->event->nextOrderNo((int)$order['store_id']);
            $now = time();
            Db::name('catering_order')->insert([
                'order_no' => $newOrderNo, 'store_id' => (int)$order['store_id'],
                'session_id' => (int)$order['session_id'], 'order_type' => (string)$order['order_type'],
                'status' => 'processing', 'source' => (string)$order['source'], 'business_date' => (int)date('Ymd'),
                'pickup_no' => '', 'round_count' => 1, 'paid_amount' => '0.00', 'held' => 0,
                'split_from' => $orderNo, 'cashier_id' => $operatorId,
                'add_time' => $now, 'update_time' => $now,
            ]);
            $newCenterItems = [];
            foreach ($moves as $itemId => $qty) {
                $qty = (int)$qty;
                $item = Db::name('catering_order_item')->where('id', (int)$itemId)
                    ->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
                if (!$item || $qty <= 0) {
                    continue;
                }
                $oi = Db::name('order_item')->where('id', (int)$item['item_id'])->lock(true)->find();
                if (!$oi) {
                    continue;
                }
                $available = (int)$oi['cart_num'] - (int)$item['voided_num'];
                if ($qty >= $available) {
                    // 整行移动：改挂新订单
                    Db::name('catering_order_item')->where('id', (int)$item['id'])->update([
                        'order_no' => $newOrderNo, 'update_time' => $now,
                    ]);
                    Db::name('order_item')->where('id', (int)$oi['id'])->update(['order_no' => $newOrderNo]);
                } else {
                    // 部分拆分：源行减量，新行入新订单
                    Db::name('order_item')->where('id', (int)$oi['id'])->update([
                        'cart_num' => (int)$oi['cart_num'] - $qty,
                        'total_price' => bcmul((string)$oi['price'], (string)((int)$oi['cart_num'] - $qty), 2),
                    ]);
                    $snap = is_string($oi['snapshot']) ? (json_decode((string)$oi['snapshot'], true) ?: []) : [];
                    Db::name('order_item')->insert([
                        'order_no' => $newOrderNo, 'product_id' => (int)$oi['product_id'], 'product_type' => 'normal',
                        'cart_num' => $qty, 'price' => (string)$oi['price'],
                        'total_price' => bcmul((string)$oi['price'], (string)$qty, 2),
                        'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE), 'add_time' => $now,
                    ]);
                    $newItemId = (int)Db::name('order_item')->where('order_no', $newOrderNo)->order('id', 'desc')->value('id');
                    Db::name('catering_order_item')->insert([
                        'item_id' => $newItemId, 'order_no' => $newOrderNo, 'store_id' => (int)$order['store_id'],
                        'round_no' => (int)$item['round_no'], 'sku_unique' => (string)$item['sku_unique'],
                        'station_code' => (string)$item['station_code'], 'kitchen_status' => (string)$item['kitchen_status'],
                        'voided_num' => 0, 'options' => $item['options'], 'note' => (string)$item['note'],
                        'add_source' => 'split', 'operator_id' => $operatorId, 'add_time' => $now, 'update_time' => $now,
                    ]);
                }
            }
            $newItems = $this->buildCenterItems($newOrderNo);
            $total = '0.00';
            foreach ($newItems as $ni) {
                $total = bcadd($total, bcmul((string)$ni['true_price'], (string)$ni['cart_num'], 2), 2);
            }
            app(OrderCenterServices::class)->createRecord([
                'order_no' => $newOrderNo, 'source_type' => 'catering_order',
                'source_id' => (int)Db::name('catering_order')->where('order_no', $newOrderNo)->value('id'),
                'order_type' => (string)$order['order_type'], 'uid' => (int)$center['uid'], 'order_category' => 0,
                'product_type' => 'catering', 'status_code' => 'processing', 'pay_status' => 0,
                'total_price' => $total, 'pay_price' => $total, 'pay_postage' => '0.00', 'pay_type' => 'catering',
                'store_id' => (int)$order['store_id'], 'shipping_type' => 2,
                'title' => '拆单-' . $orderNo, 'total_num' => 0,
                'extra_info' => ['items' => $newItems],
            ]);
            $this->rewriteCenterItems($orderNo);
            $this->event->emit((int)$order['store_id'], 'order.updated', ['order_no' => $orderNo, 'action' => 'split', 'new_order_no' => $newOrderNo]);
            Db::commit();
            return $newOrderNo;
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 撤销拆单：未收款的拆单并回原单 */
    public function unsplit(string $splitOrderNo, int $operatorId): void
    {
        Db::startTrans();
        try {
            $split = $this->lock($splitOrderNo);
            if ((string)$split['split_from'] === '') {
                throw new \think\Exception('该订单不是拆单');
            }
            if (bccomp((string)$split['paid_amount'], '0', 2) > 0) {
                throw new \think\Exception('拆单已有收款，请先退款');
            }
            $originNo = (string)$split['split_from'];
            $this->lock($originNo);
            $now = time();
            Db::name('catering_order_item')->where('order_no', $splitOrderNo)->update(['order_no' => $originNo, 'update_time' => $now]);
            Db::name('order_item')->where('order_no', $splitOrderNo)->update(['order_no' => $originNo]);
            Db::name('catering_order')->where('order_no', $splitOrderNo)
                ->update(['status' => 'canceled', 'update_time' => $now]);
            $center = Db::name('order_center')->where('order_no', $splitOrderNo)->find();
            if ($center && (int)$center['pay_status'] === 0) {
                app(OrderCenterServices::class)->syncStatus($splitOrderNo, 'canceled', []);
            }
            $this->rewriteCenterItems($originNo);
            $this->event->emit((int)$split['store_id'], 'order.updated', ['order_no' => $originNo, 'action' => 'unsplit', 'from' => $splitOrderNo]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    public function detail(string $orderNo): array
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->find();
        if (!$order) {
            throw new \think\Exception('订单不存在');
        }
        $order['items'] = $this->orderItems($orderNo);
        $order['payments'] = Db::name('catering_payment')->where('order_no', $orderNo)
            ->where('is_del', 0)->select()->toArray();
        $center = Db::name('order_center')->where('order_no', $orderNo)->find();
        $order['total_price'] = (string)($center['total_price'] ?? '0.00');
        $order['pay_price'] = (string)($center['pay_price'] ?? '0.00');
        $order['table_no'] = (string)($order['table_no'] ?? '');
        return $order;
    }

    public function lists(int $storeId, string $status = '', int $page = 1, int $limit = 20): array
    {
        $query = Db::name('catering_order')->where('store_id', $storeId)->where('is_del', 0);
        if ($status !== '') {
            $query->where('status', $status);
        }
        $count = (clone $query)->count();
        $list = $query->order('id', 'desc')->page($page, $limit)->select()->toArray();
        if (!$list) {
            return ['list' => [], 'data' => [], 'count' => $count];
        }
        // 批量预取中台金额与菜品明细，消除逐单查询（N+1）
        $orderNos = array_map(static fn($r) => (string)$r['order_no'], $list);
        $centerMap = [];
        foreach (Db::name('order_center')->where('order_no', 'in', $orderNos)
            ->field('order_no,total_price,pay_price')->select()->toArray() as $c) {
            $centerMap[(string)$c['order_no']] = $c;
        }
        $itemMap = $this->orderItemsBatch($orderNos);
        foreach ($list as &$row) {
            $no = (string)$row['order_no'];
            $center = $centerMap[$no] ?? null;
            $row['total_price'] = (string)($center['total_price'] ?? '0.00');
            $row['pay_price'] = (string)($center['pay_price'] ?? '0.00');
            $row['items'] = $itemMap[$no] ?? [];
        }
        return ['list' => $list, 'data' => $list, 'count' => $count];
    }

    /** 批量取订单菜品明细（两次查询覆盖全部订单，内存组装） */
    private function orderItemsBatch(array $orderNos): array
    {
        $rows = Db::name('catering_order_item')->where('order_no', 'in', $orderNos)
            ->where('is_del', 0)->select()->toArray();
        if (!$rows) {
            return [];
        }
        $itemIds = array_values(array_unique(array_map(static fn($r) => (int)$r['item_id'], $rows)));
        $orderItems = [];
        foreach (array_chunk($itemIds, 500) as $chunk) {
            foreach (Db::name('order_item')->where('id', 'in', $chunk)->select()->toArray() as $oi) {
                $orderItems[(int)$oi['id']] = $oi;
            }
        }
        $map = [];
        foreach ($rows as $item) {
            $oi = $orderItems[(int)$item['item_id']] ?? null;
            if (!$oi) {
                continue;
            }
            $snap = is_string($oi['snapshot']) ? (json_decode((string)$oi['snapshot'], true) ?: []) : [];
            $num = (int)$oi['cart_num'] - (int)$item['voided_num'];
            if ($num <= 0) {
                continue;
            }
            $map[(string)$item['order_no']][] = [
                'id'           => (int)$item['id'],
                'product_id'   => (int)$oi['product_id'],
                'product_name' => (string)($snap['product_name'] ?? ''),
                'cart_num'     => $num,
                'price'        => (string)$oi['price'],
                'total_price'  => (string)$oi['total_price'],
                'kitchen_status' => (string)$item['kitchen_status'],
                'round_no'     => (int)$item['round_no'],
            ];
        }
        return $map;
    }

    /** 订单菜品明细（order_item 关联出名称/数量/单价，退菜数扣除） */
    private function orderItems(string $orderNo): array
    {
        $items = Db::name('catering_order_item')->where('order_no', $orderNo)
            ->where('is_del', 0)->select()->toArray();
        $result = [];
        foreach ($items as $item) {
            $oi = Db::name('order_item')->find((int)$item['item_id']);
            if (!$oi) {
                continue;
            }
            $snap = is_string($oi['snapshot']) ? (json_decode((string)$oi['snapshot'], true) ?: []) : [];
            $num = (int)$oi['cart_num'] - (int)$item['voided_num'];
            if ($num <= 0) {
                continue;
            }
            $result[] = [
                'id'           => (int)$item['id'],
                'product_id'   => (int)$oi['product_id'],
                'product_name' => (string)($snap['product_name'] ?? ''),
                'cart_num'     => $num,
                'price'        => (string)$oi['price'],
                'total_price'  => (string)$oi['total_price'],
                'kitchen_status' => (string)$item['kitchen_status'],
                'round_no'     => (int)$item['round_no'],
            ];
        }
        return $result;
    }

    // ==================== 内部 ====================

    private function lock(string $orderNo): array
    {
        $order = Db::name('catering_order')->where('order_no', $orderNo)->where('is_del', 0)->lock(true)->find();
        if (!$order) {
            throw new \think\Exception('订单不存在');
        }
        return $order;
    }

    private function insertItems(string $orderNo, int $storeId, array $lines, int $round, string $source, int $operatorId): void
    {
        $now = time();
        foreach ($lines as $line) {
            // 订单明细主表（eb_order_item 首个使用方，方案 2.1）
            Db::name('order_item')->insert([
                'order_no'     => $orderNo,
                'product_id'   => (int)$line['product_id'],
                'product_type' => 'normal',
                'cart_num'     => (int)$line['num'],
                'price'        => (string)$line['true_price'],
                'total_price'  => bcmul((string)$line['true_price'], (string)$line['num'], 2),
                'snapshot'     => json_encode([
                    'product_name' => (string)$line['store_name'],
                    'image'        => (string)$line['image'],
                    'sku_unique'   => (string)$line['sku_unique'],
                    'original_price' => (string)$line['price'],
                    'options'      => (array)($line['options'] ?? []),
                    'note'         => (string)($line['note'] ?? ''),
                ], JSON_UNESCAPED_UNICODE),
                'add_time'     => $now,
            ]);
            $itemId = (int)Db::name('order_item')->where('order_no', $orderNo)
                ->where('product_id', (int)$line['product_id'])->order('id', 'desc')->value('id');
            Db::name('catering_order_item')->insert([
                'item_id'        => $itemId,
                'order_no'       => $orderNo,
                'store_id'       => $storeId,
                'round_no'       => $round,
                'sku_unique'     => (string)$line['sku_unique'],
                'station_code'   => (string)($line['station_code'] ?? ''),
                'kitchen_status' => 'pending',
                'voided_num'     => 0,
                'options'        => json_encode((array)($line['options'] ?? []), JSON_UNESCAPED_UNICODE),
                'note'           => (string)($line['note'] ?? ''),
                'add_source'     => $source,
                'operator_id'    => $operatorId,
                'add_time'       => $now,
                'update_time'    => $now,
            ]);
        }
    }

    private function restoreItems(string $orderNo, int $storeId): void
    {
        $items = Db::name('catering_order_item')->where('order_no', $orderNo)->where('is_del', 0)->select()->toArray();
        foreach ($items as $item) {
            $cartNum = (int)Db::name('order_item')->where('id', (int)$item['item_id'])->value('cart_num');
            $num = $cartNum - (int)$item['voided_num'];
            if ($num <= 0) {
                continue;
            }
            $pid = (int)Db::name('order_item')->where('id', (int)$item['item_id'])->value('product_id');
            app(\crmeb\trade\product\ProductTypeRegistry::class)->get('catering')->incStock($pid, (string)$item['sku_unique'], $num);
            $this->dish->incSoldout($storeId, $pid, $num);
        }
    }

    private function buildCenterItems(string $orderNo): array
    {
        $rows = Db::name('catering_order_item')->where('order_no', $orderNo)->where('is_del', 0)->select()->toArray();
        $result = [];
        foreach ($rows as $row) {
            $oi = Db::name('order_item')->find((int)$row['item_id']);
            $snap = is_string($oi['snapshot'] ?? null) ? (json_decode((string)$oi['snapshot'], true) ?: []) : [];
            $result[] = [
                'cart_id'     => (int)$row['item_id'],
                'product_id'  => (int)($oi['product_id'] ?? 0),
                'cart_num'    => (int)($oi['cart_num'] ?? 0) - (int)$row['voided_num'],
                'price'       => (string)($snap['original_price'] ?? $oi['price'] ?? '0.00'),
                'true_price'  => (string)($oi['price'] ?? '0.00'),
                'store_name'  => (string)($snap['product_name'] ?? ''),
                'image'       => (string)($snap['image'] ?? ''),
                'attr_info'   => ['unique' => (string)$row['sku_unique'], 'options' => $row['options'], 'note' => $row['note']],
            ];
        }
        return $result;
    }

    private function rewriteCenterItems(string $orderNo): void
    {
        $center = Db::name('order_center')->where('order_no', $orderNo)->find();
        if (!$center) {
            return;
        }
        $extra = is_string($center['extra_info']) ? (json_decode($center['extra_info'], true) ?: []) : (array)$center['extra_info'];
        $extra['items'] = $this->buildCenterItems($orderNo);
        Db::name('order_center')->where('order_no', $orderNo)->update([
            'extra_info' => json_encode($extra, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
