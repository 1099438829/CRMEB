<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 交接班（方案 5.4）：开班备用金、班次汇总、实点现金与长短款
 * 有 unknown 分笔不允许交班
 */
class ShiftService
{
    public function open(int $storeId, int $adminId, int $terminalId, string $openingCash): array
    {
        $exists = Db::name('catering_shift')->where('store_id', $storeId)
            ->where('status', 'open')->where('is_del', 0)->find();
        if ($exists) {
            throw new \think\Exception('当前已有未交班的班次');
        }
        $now = time();
        Db::name('catering_shift')->insert([
            'shift_no'     => 'SH' . date('ymd') . substr((string)$now, -4),
            'store_id'     => $storeId,
            'terminal_id'  => $terminalId,
            'admin_id'     => $adminId,
            'status'       => 'open',
            'opening_cash' => $openingCash,
            'expected_cash' => $openingCash,
            'counted_cash' => '0.00',
            'diff_amount'  => '0.00',
            'open_time'    => $now,
            'add_time'     => $now,
            'update_time'  => $now,
        ]);
        return Db::name('catering_shift')->where('store_id', $storeId)->order('id', 'desc')->find();
    }

    public function current(int $storeId): array
    {
        $shift = Db::name('catering_shift')->where('store_id', $storeId)
            ->where('status', 'open')->where('is_del', 0)->order('id', 'desc')->find();
        if (!$shift) {
            return [];
        }
        $shift['summary'] = $this->summary((int)$shift['id']);
        $shift['unsettled'] = Db::name('catering_payment')->where('store_id', $storeId)
            ->where('status', 'in', ['paying', 'unknown'])->count();
        return $shift;
    }

    public function close(int $storeId, int $shiftId, string $countedCash, int $adminId, string $remark = ''): array
    {
        $shift = Db::name('catering_shift')->where('id', $shiftId)
            ->where('store_id', $storeId)->where('status', 'open')->lock(true)->find();
        if (!$shift) {
            throw new \think\Exception('班次不存在或已交班');
        }
        $unknown = Db::name('catering_payment')->where('store_id', $storeId)
            ->where('shift_id', $shiftId)->where('status', 'in', ['paying', 'unknown'])->count();
        if ($unknown > 0) {
            throw new \think.Exception('还有处理中的收款分笔，不能交班');
        }
        $summary = $this->summary($shiftId);
        $expected = bcadd((string)$shift['opening_cash'], (string)($summary['cash']['amount'] ?? '0.00'), 2);
        $expected = bcsub($expected, (string)($summary['cash']['refund'] ?? '0.00'), 2);
        $diff = bcsub($countedCash, $expected, 2);
        $now = time();
        Db::name('catering_shift')->where('id', $shiftId)->update([
            'status'        => 'closed',
            'expected_cash' => $expected,
            'counted_cash'  => $countedCash,
            'diff_amount'   => $diff,
            'summary'       => json_encode($summary, JSON_UNESCAPED_UNICODE),
            'remark'        => $remark,
            'close_time'    => $now,
            'update_time'   => $now,
        ]);
        app(AuditService::class)->log($storeId, 'shift_close', 'shift', (string)$shiftId, [
            'expected' => $expected, 'counted' => $countedCash, 'diff' => $diff, 'remark' => $remark,
        ], $adminId);
        return Db::name('catering_shift')->find($shiftId);
    }

    /** 班次按渠道汇总（收款、退款、笔数） */
    public function summary(int $shiftId): array
    {
        $result = [];
        $rows = Db::name('catering_payment')->where('shift_id', $shiftId)
            ->where('status', 'success')->where('is_del', 0)->select()->toArray();
        foreach ($rows as $row) {
            $ch = (string)$row['channel'];
            if (!isset($result[$ch])) {
                $result[$ch] = ['amount' => '0.00', 'refund' => '0.00', 'count' => 0];
            }
            $result[$ch]['amount'] = bcadd($result[$ch]['amount'], (string)$row['amount'], 2);
            $result[$ch]['count']++;
        }
        $refunds = Db::name('catering_payment_refund')->where('shift_id', $shiftId)
            ->where('status', 'success')->where('is_del', 0)->select()->toArray();
        foreach ($refunds as $row) {
            $ch = (string)$row['channel'];
            if (!isset($result[$ch])) {
                $result[$ch] = ['amount' => '0.00', 'refund' => '0.00', 'count' => 0];
            }
            $result[$ch]['refund'] = bcadd($result[$ch]['refund'], (string)$row['amount'], 2);
        }
        return $result;
    }
}
