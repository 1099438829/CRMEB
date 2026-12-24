<?php
declare(strict_types=1);

namespace modules\product\catering\controller\admin;

use app\adminapi\controller\AuthController;
use modules\product\catering\service\DishService;
use modules\product\catering\service\TableService;
use think\facade\Db;

/** 门店管理：区域、桌台、会话、菜品、估清 */
class StoreController extends AuthController
{
    /** 门店列表：系统门店 + 餐饮设置（左连接，未初始化也显示） */
    public function stores()
    {
        $keyword = (string)$this->request->get('keyword', '');
        $query = Db::name('system_store')->where('is_del', 0);
        if ($keyword !== '') {
            $query->where('name|intro', 'like', '%' . $keyword . '%');
        }
        $stores = $query->field('id,name,intro,image')->order('id', 'desc')->select()->toArray();
        $ext = Db::name('catering_store')->where('is_del', 0)->select()->toArray();
        $map = [];
        foreach ($ext as $row) {
            $map[(int)$row['store_id']] = $row;
        }
        foreach ($stores as &$store) {
            $store['catering'] = $map[(int)$store['id']] ?? null;
        }
        return app('json')->success($stores);
    }

    /** 保存门店餐饮设置（upsert） */
    public function saveStore()
    {
        $params = $this->request->postMore([
            ['store_id', 0], ['dine_pay_mode', 'postpay'], ['open_mode', 'staff'],
            ['round_confirm', 1], ['auto_accept', 0], ['day_cutoff', '04:00'], ['pay_timeout_min', 15],
        ]);
        $storeId = (int)$params['store_id'];
        if ($storeId <= 0 || !Db::name('system_store')->where('id', $storeId)->where('is_del', 0)->find()) {
            throw new \think\Exception('门店不存在');
        }
        unset($params['store_id']);
        $exists = Db::name('catering_store')->where('store_id', $storeId)->where('is_del', 0)->find();
        $data = [
            'dine_pay_mode' => in_array($params['dine_pay_mode'], ['postpay', 'prepay'], true) ? $params['dine_pay_mode'] : 'postpay',
            'open_mode' => in_array($params['open_mode'], ['staff', 'self'], true) ? $params['open_mode'] : 'staff',
            'round_confirm' => (int)$params['round_confirm'] ? 1 : 0,
            'auto_accept' => (int)$params['auto_accept'] ? 1 : 0,
            'day_cutoff' => (string)$params['day_cutoff'],
            'pay_timeout_min' => max(1, (int)$params['pay_timeout_min']),
            'update_time' => time(),
        ];
        if ($exists) {
            Db::name('catering_store')->where('id', (int)$exists['id'])->update($data);
        } else {
            $data['store_id'] = $storeId;
            $data['add_time'] = time();
            $data['is_del'] = 0;
            Db::name('catering_store')->insert($data);
        }
        return app('json')->success();
    }

    public function areas(TableService $service)
    {
        return app('json')->success($service->listAreas((int)$this->request->get('store_id')));
    }

    public function saveArea(TableService $service)
    {
        $id = $service->saveArea((int)$this->request->post('store_id'), (int)$this->request->post('id', 0), $this->request->postMore([['name', ''], ['sort', 0]]));
        return app('json')->success(['id' => $id]);
    }

    public function deleteArea(TableService $service, string $id)
    {
        $service->deleteArea((int)$this->request->get('store_id'), (int)$id);
        return app('json')->success();
    }

    public function tables(TableService $service)
    {
        return app('json')->success($service->listTables((int)$this->request->get('store_id')));
    }

    public function saveTable(TableService $service)
    {
        $data = $this->request->postMore([['area_id', 0], ['table_no', ''], ['seats', 0], ['status', 'enabled']]);
        // 兼容前端以 name 传桌名
        if ((string)$data['table_no'] === '') {
            $data['table_no'] = (string)$this->request->post('name', '');
        }
        $id = $service->saveTable((int)$this->request->post('store_id'), (int)$this->request->post('id', 0), $data);
        return app('json')->success(['id' => $id]);
    }

    public function deleteTable(TableService $service, string $id)
    {
        $service->deleteTable((int)$this->request->get('store_id'), (int)$id);
        return app('json')->success();
    }

    public function resetQrcode(TableService $service, string $id)
    {
        return app('json')->success(['qr_version' => $service->resetQrcode((int)$this->request->post('store_id'), (int)$id)]);
    }

    public function openSession(TableService $service)
    {
        $storeId = (int)$this->request->post('store_id');
        $tableIds = (array)$this->request->post('table_ids', []);
        $guestNum = (int)$this->request->post('guest_num', 0);
        return app('json')->success(['session_id' => $service->openSession($storeId, $tableIds, $guestNum, (int)$this->request->adminId)]);
    }

    public function transferSession(TableService $service, string $id)
    {
        $service->transfer((int)$this->request->post('store_id'), (int)$id, (int)$this->request->post('to_table_id'), (int)$this->request->adminId);
        return app('json')->success();
    }

    public function mergeSession(TableService $service)
    {
        $service->merge((int)$this->request->post('store_id'), (array)$this->request->post('session_ids', []), (int)$this->request->post('main_session_id'), (int)$this->request->adminId);
        return app('json')->success();
    }

    public function closeSession(TableService $service, string $id)
    {
        $service->closeSession((int)$this->request->post('store_id'), (int)$id);
        return app('json')->success();
    }

    public function cleaned(TableService $service, string $id)
    {
        $service->cleaned((int)$this->request->post('store_id'), (int)$id);
        return app('json')->success();
    }

    public function menu(DishService $service)
    {
        return app('json')->success($service->menu((int)$this->request->get('store_id')));
    }

    public function saveDishExt(DishService $service)
    {
        $productId = (int)$this->request->post('product_id');
        return app('json')->success(['id' => $service->saveDishExt($productId, $this->request->postMore([['status', 'on'], ['station_code', ''], ['option_group_ids', []], ['track_stock', 0], ['sort', 0]]))]);
    }

    public function saveOptionGroup(DishService $service)
    {
        $id = $service->saveOptionGroup((int)$this->request->post('id', 0), $this->request->postMore([['name', ''], ['is_required', 0], ['is_multi', 0], ['options', []], ['sort', 0]]));
        return app('json')->success(['id' => $id]);
    }

    public function saveStation(DishService $service)
    {
        $id = $service->saveStation((int)$this->request->post('store_id'), (int)$this->request->post('id', 0), $this->request->postMore([['station_code', ''], ['name', ''], ['printer_id', 0], ['backup_printer_id', 0]]));
        return app('json')->success(['id' => $id]);
    }

    public function setSoldout(DishService $service)
    {
        $service->setSoldout((int)$this->request->post('store_id'), (int)$this->request->post('product_id'), (int)$this->request->post('remain_num', 0), (int)$this->request->adminId);
        return app('json')->success();
    }
}
