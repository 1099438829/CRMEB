<?php
declare(strict_types=1);

namespace modules\product\catering\controller\device;

use modules\product\catering\service\AnnounceService;
use modules\product\catering\service\PrintService;
use think\facade\Db;
use think\Request;

/**
 * 设备侧接口：收款音响、打印代理（方案 5.5 / 5.10）
 * 设备序列号 + 注册密钥鉴权在接入层补全，此处校验设备已登记
 */
class DeviceController
{
    private function resolveStore(Request $request): int
    {
        $sn = (string)$request->post('device_sn', $request->get('device_sn', ''));
        $speaker = Db::name('catering_speaker')->where('device_sn', $sn)->where('is_del', 0)->find();
        if ($speaker) {
            Db::name('catering_speaker')->where('id', (int)$speaker['id'])
                ->update(['last_active' => time(), 'status' => 'online', 'update_time' => time()]);
            return (int)$speaker['store_id'];
        }
        $printer = Db::name('catering_printer')->where('device_addr', $sn)->where('is_del', 0)->find();
        if ($printer) {
            return (int)$printer['store_id'];
        }
        throw new \think\Exception('设备未登记');
    }

    public function heartbeat(Request $request)
    {
        return app('json')->success(['store_id' => $this->resolveStore($request), 'time' => time()]);
    }

    public function announces(AnnounceService $service, Request $request)
    {
        $storeId = $this->resolveStore($request);
        return app('json')->success($service->pull($storeId, (int)$request->get('after_id', 0)));
    }

    public function played(AnnounceService $service, Request $request, string $id)
    {
        $this->resolveStore($request);
        $service->markPlayed((int)$id);
        return app('json')->success();
    }

    public function leasePrintJobs(PrintService $service, Request $request)
    {
        $storeId = $this->resolveStore($request);
        $printerId = (int)$request->post('printer_id');
        $token = (string)$request->post('lease_token', md5(uniqid('', true)));
        return app('json')->success($service->lease($storeId, $printerId, $token));
    }

    public function ackPrintJob(PrintService $service, Request $request, string $id)
    {
        $this->resolveStore($request);
        $status = (string)$request->post('status', 'printed');
        if (!in_array($status, ['sent', 'printed', 'failed', 'uncertain'], true)) {
            throw new \think\Exception('状态不合法');
        }
        $service->ack((int)$id, $status, (string)$request->post('provider_job_id', ''), (string)$request->post('error', ''));
        return app('json')->success();
    }
}
