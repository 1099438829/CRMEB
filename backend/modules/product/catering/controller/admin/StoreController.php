<?php
declare(strict_types=1);

namespace modules\product\catering\controller\admin;

use app\adminapi\controller\AuthController;
use modules\product\catering\service\DishService;
use modules\product\catering\service\TableService;

/** 门店管理：区域、桌台、会话、菜品、估清 */
class StoreController extends AuthController
{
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
        $id = $service->saveTable((int)$this->request->post('store_id'), (int)$this->request->post('id', 0), $this->request->postMore([['area_id', 0], ['table_no', ''], ['seats', 0], ['status', 'enabled']]));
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
