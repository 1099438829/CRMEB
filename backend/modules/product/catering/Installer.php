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
        // path 与 PC 后台前端路由（frontend/admin/src/pages/plugin/catering/routes.js）一一对应
        return [
            ['menu_name' => '餐饮管理', 'menu_key' => 'catering', 'pid' => 0, 'icon' => 'iconcanyin',
             'menu_path' => '/admin/catering', 'path' => '/admin/catering/store', 'unique_auth' => 'admin-catering',
             'sort' => 60, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '餐饮门店', 'menu_key' => 'catering_store', 'parent_key' => 'catering',
             'api_url' => 'catering/stores', 'methods' => 'GET', 'menu_path' => '/admin/catering/store', 'path' => '/admin/catering/store',
             'unique_auth' => 'admin-catering-store-index', 'sort' => 1, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '桌台区域', 'menu_key' => 'catering_table', 'parent_key' => 'catering',
             'api_url' => 'catering/tables', 'methods' => 'GET', 'menu_path' => '/admin/catering/tables', 'path' => '/admin/catering/tables',
             'unique_auth' => 'admin-catering-tables-index', 'sort' => 2, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '菜品管理', 'menu_key' => 'catering_dish', 'parent_key' => 'catering',
             'api_url' => 'catering/menu', 'methods' => 'GET', 'menu_path' => '/admin/catering/dishes', 'path' => '/admin/catering/dishes',
             'unique_auth' => 'admin-catering-dishes-index', 'sort' => 3, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '餐饮设备', 'menu_key' => 'catering_device', 'parent_key' => 'catering',
             'api_url' => 'catering/printers', 'methods' => 'GET', 'menu_path' => '/admin/catering/device', 'path' => '/admin/catering/device',
             'unique_auth' => 'admin-catering-device-index', 'sort' => 4, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '外卖与团购平台', 'menu_key' => 'catering_platform', 'parent_key' => 'catering',
             'api_url' => 'catering/platform_shops', 'methods' => 'GET', 'menu_path' => '/admin/catering/platform', 'path' => '/admin/catering/platform',
             'unique_auth' => 'admin-catering-platform-index', 'sort' => 5, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '点餐首页装修', 'menu_key' => 'catering_diy', 'parent_key' => 'catering',
             'api_url' => 'catering/diy_home', 'methods' => 'GET', 'menu_path' => '/admin/catering/diy', 'path' => '/admin/catering/diy',
             'unique_auth' => 'admin-catering-diy-index', 'sort' => 3, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '餐饮报表', 'menu_key' => 'catering_report', 'parent_key' => 'catering',
             'api_url' => 'catering/dashboard', 'methods' => 'GET', 'menu_path' => '/admin/catering/report', 'path' => '/admin/catering/report',
             'unique_auth' => 'admin-catering-report-index', 'sort' => 6, 'is_show' => 1, 'auth_type' => 1],
            ['menu_name' => '班次记录', 'menu_key' => 'catering_shifts', 'parent_key' => 'catering',
             'api_url' => 'catering/shifts', 'methods' => 'GET', 'menu_path' => '/admin/catering/shifts', 'path' => '/admin/catering/shifts',
             'unique_auth' => 'admin-catering-shifts-index', 'sort' => 7, 'is_show' => 1, 'auth_type' => 1],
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
        $count += $this->seedLangPack();
        // 点餐首页默认装修模板入 eb_diy（联动商城 DIY 基础设施，模板独立）
        $count += (new \modules\product\catering\service\DiyHomeService())->seedDefault();
        return $count;
    }

    /**
     * 客户端英文词条种子：写入 eb_lang_code（用户端 is_admin=0），供 /api/get_lang_json 下发
     * 幂等：同语言类型 + code 已存在则跳过；系统未启用英文语言时静默跳过
     */
    protected function seedLangPack(): int
    {
        $typeId = (int)Db::name('lang_type')->where('file_name', 'en_us')
            ->where('status', 1)->where('is_del', 0)->value('id');
        if ($typeId <= 0) {
            return 0;
        }
        $en = include root_path() . 'app/lang/en_us.php';
        if (!is_array($en)) {
            return 0;
        }
        $keys = $this->clientLangKeys();
        $count = 0;
        foreach ($keys as $zh) {
            if (!isset($en[$zh])) {
                continue;
            }
            $exists = Db::name('lang_code')->where('type_id', $typeId)
                ->where('code', $zh)->where('is_admin', 0)->find();
            if ($exists) {
                continue;
            }
            Db::name('lang_code')->insert([
                'type_id'      => $typeId,
                'code'         => $zh,
                'remarks'      => '餐饮客户端',
                'lang_explain' => (string)$en[$zh],
                'is_admin'     => 0,
            ]);
            $count++;
        }
        if ($count > 0) {
            // 失效客户端语言包缓存，下次 get_lang_json 重新构建
            \crmeb\services\CacheService::delete('api_lang_en_us');
        }
        return $count;
    }

    /** 餐饮客户端词条 key（与前端 $t('中文') 文案一致） @return string[] */
    protected function clientLangKeys(): array
    {
        return [
            '扫码点餐', '请扫描餐桌上的二维码，或输入桌码', '桌码，如 1-3-0', '确认桌码', '扫一扫',
            '请输入桌码', '桌码无效', '桌码已失效，请联系服务员', '自提点餐', '就餐中',
            '该分类暂无菜品', '已估清', '共{n}件', '提交下单', '下单中…', '订单结果', '取餐号',
            '订单号', '桌台', '金额', '已付', '待支付', '商家制作中', '已出餐', '已完成', '已取消',
            '已下单，待商家确认', '处理中', '订单加载中…', '取消订单', '确认取消该订单？', '刷新状态', '订单不存在',
            '门店工作台', '今日营收', '待接单', '订单数', '桌台状态', '刷新', '空闲', '待清台', '暂无桌台',
            '快捷入口', '订单管理', '快速估清', '菜品ID', '剩余数量（0=售罄，-1=恢复）', '确定', '取消',
            '已生效', '请输入菜品ID', '门店订单', '全部', '制作中', '出餐', '接单', '拒单', '退款', '暂无订单',
            '已接单', '已拒单', '请输入拒单原因', '商家拒单', '退款金额（已付 ¥{n}）', '金额无效', '退款已提交',
            '加载失败', '商家小程序退款', '保存', '操作', '状态', '暂无数据', '加载中', '扫码取消',
        ];
    }
}
