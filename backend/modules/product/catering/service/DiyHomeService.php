<?php
declare(strict_types=1);

namespace modules\product\catering\service;

use think\facade\Db;

/**
 * 点餐首页 DIY 装修（参考后台 app 装修体系，联动商城 eb_diy 配置基础设施）
 *
 * 独立性约定（防止与商城首页互相干扰）：
 * - 模板存 eb_diy，template_name 恒为 catering_home、type=9、status=0（不参与商城首页启用切换）
 * - 「启用」语义用 is_show=1 表达，由本服务自管；商城 getDiy(0)/setStatus 已排除本模板
 * - 组件 JSON 节点结构对齐商城 DIY（[{name, title, ...props}]），通用组件字段与商城组件兼容
 */
class DiyHomeService
{
    public const TEMPLATE_NAME = 'catering_home';
    public const TEMPLATE_TYPE = 9;

    /** 组件白名单：点餐专属 + 通用（字段对齐商城 DIY 习惯） */
    public const COMPONENTS = [
        'banner'     => '轮播图',
        'notice'     => '公告',
        'tableInfo'  => '桌台信息',
        'cateNav'    => '分类导航',
        'hotDishes'  => '热销菜品',
        'orderEntry' => '点餐入口',
        'blankLine'  => '分隔线',
    ];

    /** 顾客端：点餐首页数据（启用模板优先，缺省回退内置默认） */
    public function home(): array
    {
        $row = Db::name('diy')->where('template_name', self::TEMPLATE_NAME)
            ->where('is_del', 0)->where('is_show', 1)->order('id', 'desc')->find();
        $value = null;
        if ($row && !empty($row['value'])) {
            $decoded = json_decode((string)$row['value'], true);
            if (is_array($decoded) && $decoded) {
                $value = $decoded;
            }
        }
        if ($value === null) {
            $value = $this->defaultTemplate();
        }
        return ['is_diy' => 1, 'value' => $this->filterComponents($value)];
    }

    /** 管理端：当前模板（含 id 与原始配置，供装修器编辑） */
    public function detail(): array
    {
        $row = Db::name('diy')->where('template_name', self::TEMPLATE_NAME)
            ->where('is_del', 0)->order('id', 'desc')->find();
        $value = null;
        if ($row && !empty($row['value'])) {
            $decoded = json_decode((string)$row['value'], true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }
        return [
            'id'           => $row ? (int)$row['id'] : 0,
            'name'         => $row ? (string)$row['name'] : '点餐首页',
            'is_show'      => $row ? (int)$row['is_show'] : 1,
            'value'        => $value ?? $this->defaultTemplate(),
            'components'   => self::COMPONENTS,
            'using_default' => $value === null,
        ];
    }

    /** 管理端：保存模板（upsert，恒 status=0 / type=9，独立于商城首页启用机制） */
    public function save(array $value, int $isShow = 1): int
    {
        $value = $this->filterComponents($value);
        if (!$value) {
            throw new \think\Exception('至少保留一个组件');
        }
        $now = time();
        $data = [
            'name'          => '点餐首页',
            'template_name' => self::TEMPLATE_NAME,
            'type'          => self::TEMPLATE_TYPE,
            'status'        => 0,
            'is_diy'        => 1,
            'is_show'       => $isShow ? 1 : 0,
            'value'         => json_encode($value, JSON_UNESCAPED_UNICODE),
            'default_value' => json_encode($this->defaultTemplate(), JSON_UNESCAPED_UNICODE),
            'update_time'   => $now,
        ];
        $row = Db::name('diy')->where('template_name', self::TEMPLATE_NAME)
            ->where('is_del', 0)->order('id', 'desc')->find();
        if ($row) {
            Db::name('diy')->where('id', (int)$row['id'])->update($data);
            return (int)$row['id'];
        }
        $data['add_time'] = $now;
        return (int)Db::name('diy')->insertGetId($data);
    }

    /** 管理端：恢复默认模板 */
    public function reset(): array
    {
        $this->save($this->defaultTemplate(), 1);
        return $this->detail();
    }

    /** 安装时种子：不存在则写入默认模板（幂等） */
    public function seedDefault(): int
    {
        $row = Db::name('diy')->where('template_name', self::TEMPLATE_NAME)
            ->where('is_del', 0)->find();
        if ($row) {
            return 0;
        }
        $this->save($this->defaultTemplate(), 1);
        return 1;
    }

    /** 剔除白名单外的组件节点（结构与商城 filterDiyValue 思路一致，运行时过滤不落库） */
    public function filterComponents(array $value): array
    {
        $result = [];
        foreach ($value as $node) {
            if (!is_array($node)) {
                continue;
            }
            $name = (string)($node['name'] ?? '');
            if (!isset(self::COMPONENTS[$name])) {
                continue;
            }
            $node['name'] = $name;
            $result[] = $node;
        }
        return array_values($result);
    }

    /**
     * 内置默认点餐首页模板（独立逻辑：门店未装修也能直接用）
     * 节点字段对齐商城 DIY 通用组件习惯（name/title/imgList 等）
     */
    public function defaultTemplate(): array
    {
        return [
            [
                'name'     => 'banner',
                'title'    => '门店横幅',
                'imgList'  => [],
                'bgColor'  => '',
            ],
            [
                'name'  => 'tableInfo',
                'title' => '桌台信息',
            ],
            [
                'name'     => 'notice',
                'title'    => '公告',
                'content'  => '欢迎光临，扫码点餐立享会员价',
            ],
            [
                'name'  => 'cateNav',
                'title' => '分类导航',
            ],
            [
                'name'     => 'hotDishes',
                'title'    => '热销菜品',
                'limit'    => 6,
                'layout'   => 'grid',
            ],
            [
                'name'  => 'orderEntry',
                'title' => '开始点餐',
                'style' => 'button',
            ],
        ];
    }
}
