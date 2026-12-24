<?php
declare(strict_types=1);

namespace modules\product\catering\controller\admin;

use app\adminapi\controller\AuthController;
use modules\product\catering\service\PlatformShopService;
use modules\product\catering\service\VoucherService;

/** 平台接入与团购核销管理 */
class PlatformController extends AuthController
{
    public function shops(PlatformShopService $service)
    {
        return app('json')->success($service->listShops((int)$this->request->get('store_id', 0)));
    }

    public function saveShop(PlatformShopService $service)
    {
        $platform = (string)$this->request->post('platform', '');
        $channel = (string)$this->request->post('channel', '');
        if ($channel === '') {
            $channel = app(\modules\product\catering\service\PlatformAdapter::class)->isDelivery($platform) ? 'delivery' : 'groupbuy';
        }
        $id = $service->saveShop((int)$this->request->post('id', 0), $this->request->postMore([
            ['store_id', 0], ['platform', ''], ['channel', $channel], ['platform_shop_id', ''],
            ['platform_shop_name', ''], ['auto_accept', 0], ['accept_window_sec', 60],
            ['capacity_per_hour', 0], ['status', 'enabled'],
        ]));
        // 传入凭据时落授权（auth_status → authorized）
        $appKey = (string)$this->request->post('app_key', '');
        $appSecret = (string)$this->request->post('app_secret', '');
        if ($id > 0 && $appKey !== '' && $appSecret !== '') {
            $service->saveAuth($id, ['app_key' => $appKey, 'app_secret' => $appSecret]);
        }
        return app('json')->success(['id' => $id]);
    }

    public function syncProducts(PlatformShopService $service)
    {
        return app('json')->success($service->syncProducts((int)$this->request->post('store_id'), (string)$this->request->post('platform')));
    }

    public function vouchers(VoucherService $service)
    {
        return app('json')->success($service->lists((int)$this->request->get('store_id')));
    }

    public function reverseVoucher(VoucherService $service)
    {
        $service->reverse((int)$this->request->post('store_id'), (int)$this->request->post('id'), (int)$this->request->adminId);
        return app('json')->success();
    }
}
