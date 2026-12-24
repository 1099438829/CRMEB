<?php
declare(strict_types=1);

namespace modules\product\catering\middleware;

use think\facade\Db;
use think\Request;

/**
 * 门店范围中间件（方案 8.3）：从员工绑定推出门店，不信任客户端传值；
 * 访问其他门店资源返回无权限
 */
class StoreScopeMiddleware
{
    public function handle(Request $request, \Closure $next)
    {
        $adminId = (int)$request->adminId;
        $staff = Db::name('catering_staff')->where('admin_id', $adminId)
            ->where('status', 1)->where('is_del', 0)->find();
        if (!$staff) {
            // 超级管理员（level=0）不受门店绑定约束，门店参数必传
            $postedStoreId = (int)$request->post('store_id', $request->get('store_id', 0));
            if ($postedStoreId <= 0) {
                throw new \think\Exception('缺少门店参数');
            }
            return $next($request);
        }
        $storeId = (int)$staff['store_id'];
        $posted = (int)$request->post('store_id', $request->get('store_id', $storeId));
        if ($posted > 0 && $posted !== $storeId) {
            throw new \think\Exception('无权访问其他门店');
        }
        $request->storeId = $storeId;
        return $next($request);
    }
}
