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
        // 菜单落 eb_system_menus（insertMenus 自动过滤现存列；parent_key 挂父菜单，方案 8.3）
        return [
            ['menu_name' => '餐饮管理', 'menu_key' => 'catering', 'pid' => 0, 'icon' => 'iconcanyin',
             'sort' => 60, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '餐饮门店', 'menu_key' => 'catering_store', 'parent_key' => 'catering',
             'api_url' => 'catering/store/list', 'methods' => 'GET', 'sort' => 1, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '桌台区域', 'menu_key' => 'catering_table', 'parent_key' => 'catering',
             'api_url' => 'catering/store/tables', 'methods' => 'GET', 'sort' => 2, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '菜品管理', 'menu_key' => 'catering_dish', 'parent_key' => 'catering',
             'api_url' => 'catering/store/dishes', 'methods' => 'GET', 'sort' => 3, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '餐饮设备', 'menu_key' => 'catering_device', 'parent_key' => 'catering',
             'api_url' => 'catering/device/list', 'methods' => 'GET', 'sort' => 4, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '外卖与团购平台', 'menu_key' => 'catering_platform', 'parent_key' => 'catering',
             'api_url' => 'catering/platform/shops', 'methods' => 'GET', 'sort' => 5, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '餐饮报表', 'menu_key' => 'catering_report', 'parent_key' => 'catering',
             'api_url' => 'catering/report/daily', 'methods' => 'GET', 'sort' => 6, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '收款对账', 'menu_key' => 'catering_payment_report', 'parent_key' => 'catering',
             'api_url' => 'catering/report/payments', 'methods' => 'GET', 'sort' => 7, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => 'POS收银台', 'menu_key' => 'catering_pos', 'parent_key' => 'catering',
             'api_url' => 'catering/pos/orders', 'methods' => 'GET', 'sort' => 8, 'is_show' => 1, 'auth_type' => 1],
        ];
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
