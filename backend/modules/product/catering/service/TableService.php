<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 区域、桌台与就餐会话（方案 3.1）
 * 开台/换台/拼台/撤台/清台；锁顺序：先 session 后 table；乐观锁 version 防并发
 */
class TableService
{
    public function listAreas(int $storeId): array
    {
        return Db::name('catering_area')->where('store_id', $storeId)->where('is_del', 0)
            ->order('sort', 'desc')->select()->toArray();
    }

    public function saveArea(int $storeId, int $id, array $data): int
    {
        $now = time();
        $row = ['store_id' => $storeId, 'name' => (string)($data['name'] ?? ''), 'sort' => (int)($data['sort'] ?? 0), 'update_time' => $now];
        if ($id > 0) {
            Db::name('catering_area')->where('id', $id)->where('store_id', $storeId)->update($row);
            return $id;
        }
        $row['add_time'] = $now;
        Db::name('catering_area')->insert($row);
        return (int)Db::name('catering_area')->where('store_id', $storeId)->order('id', 'desc')->value('id');
    }

    public function deleteArea(int $storeId, int $id): void
    {
        $used = Db::name('catering_table')->where('area_id', $id)->where('is_del', 0)->count();
        if ($used > 0) {
            throw new \think\Exception('区域下还有桌台，不能删除');
        }
        Db::name('catering_area')->where('id', $id)->where('store_id', $storeId)->update(['is_del' => 1]);
    }

    public function listTables(int $storeId): array
    {
        $rows = Db::name('catering_table')->where('store_id', $storeId)->where('is_del', 0)
            ->where('status', 'enabled')
            ->order('area_id', 'asc')->order('table_no', 'asc')->select()->toArray();
        // 进行中订单（每桌取最新未结清单）；应付金额批量预取，避免逐单查询（N+1）
        $orders = Db::name('catering_order')->where('store_id', $storeId)->where('is_del', 0)
            ->where('status', 'in', ['held', 'pending_payment', 'processing', 'ready'])
            ->order('id', 'desc')->select()->toArray();
        $payPriceMap = [];
        $orderNos = array_values(array_unique(array_map(static fn($o) => (string)$o['order_no'], $orders)));
        foreach (array_chunk($orderNos, 500) as $chunk) {
            if (!$chunk) {
                continue;
            }
            $centers = Db::name('order_center')->where('order_no', 'in', $chunk)
                ->field('order_no,pay_price')->select()->toArray();
            foreach ($centers as $c) {
                $payPriceMap[(string)$c['order_no']] = (string)$c['pay_price'];
            }
        }
        $orderBySession = [];
        foreach ($orders as $o) {
            $sid = (int)$o['session_id'];
            if ($sid > 0 && !isset($orderBySession[$sid])) {
                $orderBySession[$sid] = [
                    'order_no' => (string)$o['order_no'],
                    'status'   => (string)$o['status'],
                    'pay_price' => $payPriceMap[(string)$o['order_no']] ?? '0.00',
                ];
            }
        }
        foreach ($rows as &$row) {
            $sessionId = (int)$row['session_id'];
            $row['name'] = (string)$row['table_no'];
            $row['status'] = (int)$row['need_clean'] === 1 ? 'dirty' : ($sessionId > 0 ? 'occupied' : 'free');
            $row['session_id'] = $sessionId;
            $row['current_order'] = $sessionId > 0 ? ($orderBySession[$sessionId] ?? null) : null;
        }
        return $rows;
    }

    /** 中台应付金额（缺省回退 0） */
    private function orderPayPrice(string $orderNo): string
    {
        $v = Db::name('order_center')->where('order_no', $orderNo)->value('pay_price');
        return $v === null ? '0.00' : (string)$v;
    }

    public function saveTable(int $storeId, int $id, array $data): int
    {
        $now = time();
        $row = [
            'store_id' => $storeId,
            'area_id'  => (int)($data['area_id'] ?? 0),
            'table_no' => trim((string)($data['table_no'] ?? '')),
            'seats'    => (int)($data['seats'] ?? 0),
            'status'   => (string)($data['status'] ?? 'enabled'),
            'update_time' => $now,
        ];
        if ($row['table_no'] === '') {
            throw new \think\Exception('桌号不能为空');
        }
        if ($id > 0) {
            $exists = Db::name('catering_table')->where('table_no', $row['table_no'])
                ->where('store_id', $storeId)->where('is_del', 0)->where('id', '<>', $id)->find();
            if ($exists) {
                throw new \think\Exception('桌号已存在');
            }
            Db::name('catering_table')->where('id', $id)->where('store_id', $storeId)->update($row);
            return $id;
        }
        $exists = Db::name('catering_table')->where('table_no', $row['table_no'])
            ->where('store_id', $storeId)->where('is_del', 0)->find();
        if ($exists) {
            throw new \think\Exception('桌号已存在');
        }
        $row += ['session_id' => 0, 'need_clean' => 0, 'qr_version' => 1, 'add_time' => $now];
        Db::name('catering_table')->insert($row);
        return (int)Db::name('catering_table')->where('table_no', $row['table_no'])
            ->where('store_id', $storeId)->order('id', 'desc')->value('id');
    }

    public function deleteTable(int $storeId, int $id): void
    {
        // 软删除并改写桌号释放唯一键（方案 2.6 注释）
        Db::name('catering_table')->where('id', $id)->where('store_id', $storeId)
            ->where('session_id', 0)
            ->update(['is_del' => 1, 'table_no' => Db::raw("CONCAT(table_no, '#', id)")]);
    }

    /** 换桌码：qr_version 递增，旧码失效 */
    public function resetQrcode(int $storeId, int $id): int
    {
        Db::name('catering_table')->where('id', $id)->where('store_id', $storeId)
            ->update(['qr_version' => Db::raw('qr_version + 1'), 'update_time' => time()]);
        return (int)Db::name('catering_table')->where('id', $id)->value('qr_version');
    }

    /**
     * 开台（可多桌拼台）：返回 session_id
     */
    public function openSession(int $storeId, array $tableIds, int $guestNum, int $operatorId, string $source = 'pos'): int
    {
        if (!$tableIds) {
            throw new \think\Exception('请选择桌台');
        }
        Db::startTrans();
        try {
            foreach ($tableIds as $tid) {
                $table = Db::name('catering_table')->where('id', (int)$tid)
                    ->where('store_id', $storeId)->where('is_del', 0)->lock(true)->find();
                if (!$table) {
                    throw new \think\Exception('桌台不存在');
                }
                if ((int)$table['session_id'] > 0) {
                    throw new \think\Exception('桌台 ' . $table['table_no'] . ' 已被占用');
                }
            }
            $now = time();
            $sessionNo = 'S' . date('ymd') . substr((string)$now, -4) . random_int(10, 99);
            Db::name('catering_session')->insert([
                'session_no'   => $sessionNo,
                'store_id'     => $storeId,
                'main_table_id' => (int)$tableIds[0],
                'guest_num'    => $guestNum,
                'status'       => 'opened',
                'open_source'  => $source,
                'open_admin_id' => $operatorId,
                'business_date' => (int)date('Ymd'),
                'version'      => 0,
                'open_time'    => $now,
                'add_time'     => $now,
                'update_time'  => $now,
            ]);
            $sessionId = (int)Db::name('catering_session')->where('session_no', $sessionNo)->value('id');
            foreach ($tableIds as $tid) {
                Db::name('catering_session_table')->insert([
                    'session_id' => $sessionId, 'table_id' => (int)$tid, 'reason' => 'open',
                    'operator_id' => $operatorId, 'join_time' => $now, 'add_time' => $now,
                ]);
                Db::name('catering_table')->where('id', (int)$tid)
                    ->update(['session_id' => $sessionId, 'need_clean' => 0, 'update_time' => $now]);
            }
            Db::commit();
            return $sessionId;
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 换台：会话整体迁移到新桌 */
    public function transfer(int $storeId, int $sessionId, int $toTableId, int $operatorId): void
    {
        Db::startTrans();
        try {
            $session = $this->lockSession($storeId, $sessionId);
            $to = Db::name('catering_table')->where('id', $toTableId)
                ->where('store_id', $storeId)->where('is_del', 0)->lock(true)->find();
            if (!$to || (int)$to['session_id'] > 0) {
                throw new \think\Exception('目标桌台不可用');
            }
            $now = time();
            $oldIds = Db::name('catering_session_table')
                ->where('session_id', $sessionId)->where('leave_time', 0)->column('table_id');
            Db::name('catering_session_table')->where('session_id', $sessionId)->where('leave_time', 0)
                ->update(['leave_time' => $now, 'reason' => 'transfer']);
            foreach ($oldIds as $tid) {
                Db::name('catering_table')->where('id', (int)$tid)
                    ->update(['session_id' => 0, 'need_clean' => 1, 'update_time' => $now]);
            }
            Db::name('catering_session_table')->insert([
                'session_id' => $sessionId, 'table_id' => $toTableId, 'reason' => 'transfer',
                'operator_id' => $operatorId, 'join_time' => $now, 'add_time' => $now,
            ]);
            Db::name('catering_table')->where('id', $toTableId)
                ->update(['session_id' => $sessionId, 'need_clean' => 0, 'update_time' => $now]);
            Db::name('catering_session')->where('id', $sessionId)
                ->update(['main_table_id' => $toTableId, 'version' => $session['version'] + 1, 'update_time' => $now]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 拼台：并入主会话 */
    public function merge(int $storeId, array $sessionIds, int $mainSessionId, int $operatorId): void
    {
        Db::startTrans();
        try {
            $main = $this->lockSession($storeId, $mainSessionId);
            $now = time();
            foreach ($sessionIds as $sid) {
                $sid = (int)$sid;
                if ($sid === $mainSessionId) {
                    continue;
                }
                $sub = $this->lockSession($storeId, $sid);
                Db::name('catering_session')->where('id', $sid)->update([
                    'status' => 'merged', 'merged_to_id' => $mainSessionId, 'close_time' => $now, 'update_time' => $now,
                ]);
                $tableIds = Db::name('catering_session_table')
                    ->where('session_id', $sid)->where('leave_time', 0)->column('table_id');
                Db::name('catering_session_table')->where('session_id', $sid)->where('leave_time', 0)
                    ->update(['leave_time' => $now, 'reason' => 'merge']);
                foreach ($tableIds as $tid) {
                    Db::name('catering_session_table')->insert([
                        'session_id' => $mainSessionId, 'table_id' => (int)$tid, 'reason' => 'merge',
                        'operator_id' => $operatorId, 'join_time' => $now, 'add_time' => $now,
                    ]);
                    Db::name('catering_table')->where('id', (int)$tid)
                        ->update(['session_id' => $mainSessionId, 'update_time' => $now]);
                }
            }
            Db::name('catering_session')->where('id', $mainSessionId)
                ->update(['version' => $main['version'] + 1, 'update_time' => $now]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /** 撤台：无未结订单的会话取消 */
    public function cancelSession(int $storeId, int $sessionId): void
    {
        $this->closeWith($storeId, $sessionId, 'canceled');
    }

    /** 清台：会话关闭，桌台置待清洁 */
    public function closeSession(int $storeId, int $sessionId): void
    {
        $this->closeWith($storeId, $sessionId, 'closed');
    }

    public function cleaned(int $storeId, int $tableId): void
    {
        Db::name('catering_table')->where('id', $tableId)->where('store_id', $storeId)
            ->update(['need_clean' => 0, 'update_time' => time()]);
    }

    private function closeWith(int $storeId, int $sessionId, string $status): void
    {
        Db::startTrans();
        try {
            $this->lockSession($storeId, $sessionId);
            $unpaid = Db::name('catering_order')
                ->where('session_id', $sessionId)
                ->where('status', 'not in', ['finished', 'canceled'])
                ->count();
            if ($unpaid > 0) {
                throw new \think\Exception('会话还有未完结订单，不能清台');
            }
            $now = time();
            Db::name('catering_session')->where('id', $sessionId)->update([
                'status' => $status, 'close_time' => $now, 'update_time' => $now,
            ]);
            $tableIds = Db::name('catering_session_table')
                ->where('session_id', $sessionId)->where('leave_time', 0)->column('table_id');
            Db::name('catering_session_table')->where('session_id', $sessionId)->where('leave_time', 0)
                ->update(['leave_time' => $now]);
            foreach ($tableIds as $tid) {
                Db::name('catering_table')->where('id', (int)$tid)
                    ->update(['session_id' => 0, 'need_clean' => 1, 'update_time' => $now]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    private function lockSession(int $storeId, int $sessionId): array
    {
        $session = Db::name('catering_session')->where('id', $sessionId)
            ->where('store_id', $storeId)->where('is_del', 0)->lock(true)->find();
        if (!$session) {
            throw new \think\Exception('会话不存在');
        }
        if (!in_array((string)$session['status'], ['opened', 'dining'], true)) {
            throw new \think\Exception('会话已结束，不能操作');
        }
        return $session;
    }
}
