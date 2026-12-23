<?php
// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
declare(strict_types=1);

namespace modules\product\catering;

use crmeb\module\BaseModuleInstaller;
use think\facade\Db;

/**
 * 餐饮插件安装器
 * 建表 SQL 见 data/catering_schema.sql（与 tests/plans/餐饮系统技术方案.md 2.6–2.10 一致，共 30 张租户表）
 */
class Installer extends BaseModuleInstaller
{
    /** @var string[] 30 张租户表（不含前缀） */
    private array $tables = [
        'catering_store', 'catering_area', 'catering_table', 'catering_session', 'catering_session_table',
        'catering_order', 'catering_order_item', 'catering_dish', 'catering_option_group', 'catering_station',
        'catering_soldout', 'catering_payment', 'catering_payment_refund', 'catering_shift', 'catering_recon_diff',
        'catering_terminal', 'catering_printer', 'catering_print_job', 'catering_platform_shop', 'catering_platform_order',
        'catering_platform_product', 'catering_voucher_redeem', 'catering_speaker', 'catering_announce',
        'catering_dashboard_stat', 'catering_staff', 'catering_audit', 'catering_event', 'catering_sequence', 'catering_request',
    ];

    public function getKey(): string
    {
        return 'product_catering';
    }

    public function getName(): string
    {
        return '餐饮业务';
    }

    public function getType(): string
    {
        return 'product_type';
    }

    protected function runMigrate(): void
    {
        $file = __DIR__ . '/data/catering_schema.sql';
        if (!is_file($file)) {
            throw new \RuntimeException('餐饮建表脚本缺失: data/catering_schema.sql');
        }
        $sql = (string)file_get_contents($file);
        // 表名前缀按配置替换（脚本内为 `eb_catering_*`）
        $prefix = $this->table('');
        $sql = str_replace('`eb_', '`' . $prefix, $sql);
        foreach (preg_split('/;\s*[\r\n]+/', $sql) ?: [] as $statement) {
            $statement = trim($statement);
            if ($statement === '' || str_starts_with($statement, '--')) {
                continue;
            }
            $this->exec($statement);
        }
    }

    protected function rollbackMigrate(): void
    {
        foreach ($this->tables as $name) {
            if ($this->hasTable($name)) {
                $this->exec('DROP TABLE IF EXISTS `' . $this->table($name) . '`');
            }
        }
    }

    protected function getMenuConfig(): array
    {
        // 菜单登记随 PC 后台餐饮页面一并交付（见方案 8.3），安装器暂不内置
        return [];
    }

    /**
     * 种子数据：支付方式字典登记“餐饮收款”（不在任何端启用，仅列表显示，见方案 2.3）
     */
    protected function seed(): int
    {
        $count = 0;
        $exists = Db::name('pay_channel')->where('channel_key', 'catering')->where('is_del', 0)->find();
        if (!$exists) {
            $now = time();
            Db::name('pay_channel')->insert([
                'channel_key'        => 'catering',
                'channel_name'       => '餐饮收款',
                'platform'           => 'self',
                'channel_type'       => 'payment',
                'icon'               => '',
                'supported_platforms' => '',
                'enabled_platforms'  => '',
                'config_key_prefix'  => '',
                'driver'             => '',
                'config_fields'      => null,
                'sort'               => 0,
                'status'             => 0,
                'is_del'             => 0,
                'add_time'           => $now,
                'update_time'        => $now,
            ]);
            $count++;
        }
        return $count;
    }
}
