<?php
declare(strict_types=1);

namespace modules\product\catering\controller\admin;

use app\adminapi\controller\AuthController;
use modules\product\catering\service\AnnounceService;
use think\facade\Db;

/** 打印机与收款音响管理 */
class DeviceController extends AuthController
{
    public function printers()
    {
        return app('json')->success(Db::name('catering_printer')
            ->where('store_id', (int)$this->request->get('store_id'))->where('is_del', 0)->select()->toArray());
    }

    public function savePrinter()
    {
        $storeId = (int)$this->request->post('store_id');
        $id = (int)$this->request->post('id', 0);
        $now = time();
        $row = [
            'store_id' => $storeId,
            'name' => (string)$this->request->post('name', ''),
            'driver' => (string)$this->request->post('driver', 'cloud'),
            'device_addr' => (string)$this->request->post('device_addr', ''),
            'agent_id' => (int)$this->request->post('agent_id', 0),
            'copies' => (int)$this->request->post('copies', 1),
            'paper_width' => (int)$this->request->post('paper_width', 80),
            'status' => $this->normalizeStatus($this->request->post('status', 'enabled')),
            'update_time' => $now,
        ];
        if ($id > 0) {
            Db::name('catering_printer')->where('id', $id)->where('store_id', $storeId)->update($row);
        } else {
            $row['add_time'] = $now;
            Db::name('catering_printer')->insert($row);
            $id = (int)Db::name('catering_printer')->where('store_id', $storeId)->order('id', 'desc')->value('id');
        }
        return app('json')->success(['id' => $id]);
    }

    public function speakers()
    {
        return app('json')->success(Db::name('catering_speaker')
            ->where('store_id', (int)$this->request->get('store_id'))->where('is_del', 0)->select()->toArray());
    }

    public function saveSpeaker()
    {
        $storeId = (int)$this->request->post('store_id');
        $id = (int)$this->request->post('id', 0);
        $now = time();
        $row = [
            'store_id' => $storeId,
            'device_sn' => (string)$this->request->post('device_sn', ''),
            'driver' => (string)$this->request->post('driver', 'cloud_speaker'),
            'name' => (string)$this->request->post('name', ''),
            'volume' => (int)$this->request->post('volume', 80),
            'status' => $this->normalizeStatus($this->request->post('status', 'online'), 'online', 'offline'),
            'update_time' => $now,
        ];
        if ($id > 0) {
            Db::name('catering_speaker')->where('id', $id)->where('store_id', $storeId)->update($row);
        } else {
            $row['add_time'] = $now;
            Db::name('catering_speaker')->insert($row);
            $id = (int)Db::name('catering_speaker')->where('store_id', $storeId)->order('id', 'desc')->value('id');
        }
        return app('json')->success(['id' => $id]);
    }

    public function testSpeaker(AnnounceService $service, string $id)
    {
        $speaker = Db::name('catering_speaker')->find((int)$id);
        if (!$speaker) {
            throw new \think\Exception('音响不存在');
        }
        $service->enqueue('call', '测试播报，音响正常', 'SPEAKER-TEST-' . $id, (int)$speaker['store_id']);
        return app('json')->success();
    }

    public function announces()
    {
        return app('json')->success(Db::name('catering_announce')
            ->where('store_id', (int)$this->request->get('store_id'))
            ->order('id', 'desc')->limit(50)->select()->toArray());
    }

    /** 状态归一化：兼容前端 1/0 与 enabled/online 语义 */
    private function normalizeStatus($value, string $on = 'enabled', string $off = 'disabled'): string
    {
        if (in_array($value, [1, '1', 'true', 'enabled', 'online', 'on'], true)) {
            return $on;
        }
        if (in_array($value, [0, '0', 'false', 'disabled', 'offline', 'off'], true)) {
            return $off;
        }
        return is_string($value) && $value !== '' ? $value : $on;
    }
}
