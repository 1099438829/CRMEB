<?php
declare(strict_types=1);

namespace modules\product\catering\controller\admin;

use app\adminapi\controller\AuthController;
use modules\product\catering\service\DiyHomeService;

/** 点餐首页 DIY 装修管理（联动商城 eb_diy 基础设施，模板独立） */
class DiyController extends AuthController
{
    public function detail(DiyHomeService $service)
    {
        return app('json')->success($service->detail());
    }

    public function save(DiyHomeService $service)
    {
        $value = (array)$this->request->post('value', []);
        $isShow = (int)$this->request->post('is_show', 1);
        return app('json')->success(['id' => $service->save($value, $isShow)]);
    }

    public function reset(DiyHomeService $service)
    {
        return app('json')->success($service->reset());
    }
}
