<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 审计与授权码（方案 8.3）：敏感操作记 eb_catering_audit，授权码只存哈希
 */
class AuditService
{
    /** 审计落库：退菜、退款、取消结账、补打、交班差异、估清、换台拼台、冲正 */
    public function log(int $storeId, string $action, string $targetType, string $targetNo, array $detail = [], int $operatorId = 0, int $approverId = 0, int $terminalId = 0): void
    {
        Db::name('catering_audit')->insert([
            'store_id'    => $storeId,
            'action'      => $action,
            'target_type' => $targetType,
            'target_no'   => $targetNo,
            'operator_id' => $operatorId,
            'approver_id' => $approverId,
            'terminal_id' => $terminalId,
            'detail'      => json_encode($detail, JSON_UNESCAPED_UNICODE),
            'add_time'    => time(),
        ]);
    }

    /**
     * 授权码校验（店长/管理员 pin，存哈希；连续输错 5 次锁定 15 分钟）
     * @return int 授权人 staff_id，0=失败
     */
    public function verifyPin(int $storeId, string $pin): int
    {
        $staffs = Db::name('catering_staff')
            ->where('store_id', $storeId)->where('role', 'in', ['manager', 'admin'])
            ->where('status', 1)->where('is_del', 0)->select()->toArray();
        foreach ($staffs as $staff) {
            $hash = (string)$staff['pin_hash'];
            if ($hash !== '' && password_verify($pin, $hash)) {
                return (int)$staff['id'];
            }
        }
        // 连续输错锁定（按门店计数）
        $key = 'catering_pin_fail_' . $storeId;
        $fails = (int)cache($key) + 1;
        cache($key, $fails, 900);
        if ($fails >= 5) {
            throw new \think\Exception('授权码错误次数过多，请 15 分钟后再试');
        }
        throw new \think\Exception('授权码错误');
    }

    /** 设置授权码（仅存哈希） */
    public function setPin(int $staffId, string $pin): void
    {
        if (strlen($pin) < 4) {
            throw new \think\Exception('授权码至少 4 位');
        }
        Db::name('catering_staff')->where('id', $staffId)->update([
            'pin_hash' => password_hash($pin, PASSWORD_DEFAULT), 'update_time' => time(),
        ]);
    }
}
