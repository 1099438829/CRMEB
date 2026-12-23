<?php
declare(strict_types=1);

namespace modules\product\catering\controller\admin;

use app\adminapi\controller\AuthController;
use modules\product\catering\service\DashboardService;
use think\facade\Db;

/** 报表与数据面板 */
class ReportController extends AuthController
{
    public function dashboard(DashboardService $service)
    {
        return app('json')->success($service->realtime((int)$this->request->get('store_id')));
    }

    public function shifts()
    {
        return app('json')->success(Db::name('catering_shift')
            ->where('store_id', (int)$this->request->get('store_id'))->where('is_del', 0)
            ->order('id', 'desc')->limit(50)->select()->toArray());
    }
}
