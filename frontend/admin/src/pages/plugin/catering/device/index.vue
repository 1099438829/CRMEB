<template>
  <div class="ivu-mt">
    <el-card :bordered="false" shadow="never">
      <el-form inline>
        <el-form-item label="门店：">
          <el-select v-model="storeId" placeholder="选择门店" style="width: 220px" @change="loadAll">
            <el-option v-for="s in stores" :key="s.id" :label="s.name" :value="s.id" />
          </el-select>
        </el-form-item>
      </el-form>

      <el-tabs v-model="activeTab">
        <el-tab-pane label="小票打印机" name="printer">
          <div class="mb15">
            <el-button type="primary" :disabled="!storeId" @click="openPrinterEdit(null)">新增打印机</el-button>
          </div>
          <el-table :data="printers" v-loading="loading" row-key="id">
            <el-table-column label="名称" prop="name" min-width="120" />
            <el-table-column label="类型" width="120">
              <template #default="{ row }">{{ row.type === 'cloud' ? '云打印' : (row.type === 'agent' ? '打印代理' : '驱动打印') }}</template>
            </el-table-column>
            <el-table-column label="连接地址/设备号" min-width="160">
              <template #default="{ row }">{{ row.device_addr || row.sn || '-' }}</template>
            </el-table-column>
            <el-table-column label="档口" width="110">
              <template #default="{ row }">{{ row.station_code || '全部' }}</template>
            </el-table-column>
            <el-table-column label="联数" width="80">
              <template #default="{ row }">{{ row.copies || 1 }}</template>
            </el-table-column>
            <el-table-column label="状态" width="90">
              <template #default="{ row }">
                <el-tag :type="Number(row.status) === 1 ? 'success' : 'info'" size="small">
                  {{ Number(row.status) === 1 ? '启用' : '停用' }}
                </el-tag>
              </template>
            </el-table-column>
            <el-table-column label="操作" width="100" fixed="right">
              <template #default="{ row }">
                <el-button type="primary" text @click="openPrinterEdit(row)">编辑</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane label="收款音响" name="speaker">
          <div class="mb15">
            <el-button type="primary" :disabled="!storeId" @click="openSpeakerEdit(null)">新增音响</el-button>
          </div>
          <el-table :data="speakers" v-loading="loading" row-key="id">
            <el-table-column label="名称" prop="name" min-width="120" />
            <el-table-column label="设备序列号" prop="device_sn" min-width="150" />
            <el-table-column label="绑定门店" width="100">
              <template #default="{ row }">{{ row.store_id }}</template>
            </el-table-column>
            <el-table-column label="最后心跳" width="160">
              <template #default="{ row }">{{ row.heartbeat_time ? formatTime(row.heartbeat_time) : '-' }}</template>
            </el-table-column>
            <el-table-column label="状态" width="90">
              <template #default="{ row }">
                <el-tag :type="Number(row.status) === 1 ? 'success' : 'info'" size="small">
                  {{ Number(row.status) === 1 ? '启用' : '停用' }}
                </el-tag>
              </template>
            </el-table-column>
            <el-table-column label="操作" width="150" fixed="right">
              <template #default="{ row }">
                <el-button type="primary" text @click="openSpeakerEdit(row)">编辑</el-button>
                <el-button type="success" text @click="testSpeaker(row)">测试播报</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane label="播报记录" name="announce">
          <el-table :data="announces" v-loading="loading" row-key="id">
            <el-table-column label="类型" width="110">
              <template #default="{ row }">{{ announceTypeText(row.type) }}</template>
            </el-table-column>
            <el-table-column label="内容" prop="content" min-width="200" />
            <el-table-column label="关联单号" prop="ref_no" min-width="150" />
            <el-table-column label="状态" width="110">
              <template #default="{ row }">
                <el-tag :type="row.state === 'played' ? 'success' : (row.state === 'failed' ? 'danger' : 'warning')" size="small">
                  {{ { pending: '待播报', played: '已播报', failed: '失败' }[row.state] || row.state }}
                </el-tag>
              </template>
            </el-table-column>
            <el-table-column label="时间" width="160">
              <template #default="{ row }">{{ formatTime(row.add_time) }}</template>
            </el-table-column>
          </el-table>
        </el-tab-pane>
      </el-tabs>
    </el-card>

    <el-dialog v-model="printerVisible" :title="printerForm.id ? '编辑打印机' : '新增打印机'" width="480px" destroy-on-close>
      <el-form :model="printerForm" label-width="110px">
        <el-form-item label="名称："><el-input v-model="printerForm.name" /></el-form-item>
        <el-form-item label="类型：">
          <el-select v-model="printerForm.type" style="width: 200px">
            <el-option label="云打印" value="cloud" />
            <el-option label="打印代理" value="agent" />
            <el-option label="驱动打印" value="driver" />
          </el-select>
        </el-form-item>
        <el-form-item label="设备号/地址："><el-input v-model="printerForm.device_addr" /></el-form-item>
        <el-form-item label="档口："><el-input v-model="printerForm.station_code" placeholder="留空打印全部档口" /></el-form-item>
        <el-form-item label="联数："><el-input-number v-model="printerForm.copies" :min="1" :max="5" /></el-form-item>
        <el-form-item label="启用："><el-switch v-model="printerForm.status" :active-value="1" :inactive-value="0" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="printerVisible = false">取消</el-button>
        <el-button type="primary" @click="savePrinter">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="speakerVisible" :title="speakerForm.id ? '编辑音响' : '新增音响'" width="460px" destroy-on-close>
      <el-form :model="speakerForm" label-width="110px">
        <el-form-item label="名称："><el-input v-model="speakerForm.name" /></el-form-item>
        <el-form-item label="设备序列号："><el-input v-model="speakerForm.device_sn" /></el-form-item>
        <el-form-item label="启用："><el-switch v-model="speakerForm.status" :active-value="1" :inactive-value="0" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="speakerVisible = false">取消</el-button>
        <el-button type="primary" @click="saveSpeaker">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, getCurrentInstance } from 'vue';
import {
  cateringStoresApi, cateringPrintersApi, cateringSavePrinterApi,
  cateringSpeakersApi, cateringSaveSpeakerApi, cateringTestSpeakerApi, cateringAnnouncesApi,
} from '../api';

const { proxy } = getCurrentInstance();

const stores = ref([]);
const storeId = ref(0);
const activeTab = ref('printer');
const loading = ref(false);
const printers = ref([]);
const speakers = ref([]);
const announces = ref([]);

const printerVisible = ref(false);
const printerForm = reactive({ id: 0, name: '', type: 'cloud', device_addr: '', station_code: '', copies: 1, status: 1 });
const speakerVisible = ref(false);
const speakerForm = reactive({ id: 0, name: '', device_sn: '', status: 1 });

function formatTime(ts) {
  if (!ts) return '-';
  const d = new Date(Number(ts) * 1000);
  return d.toLocaleString('zh-CN', { hour12: false });
}

function announceTypeText(t) {
  return { payment: '收款播报', new_order: '新订单', print_alert: '打印告警', voucher: '券核销' }[t] || t;
}

function loadAll() {
  if (!storeId.value) return;
  loading.value = true;
  Promise.all([
    cateringPrintersApi({ store_id: storeId.value }),
    cateringSpeakersApi({ store_id: storeId.value }),
    cateringAnnouncesApi({ store_id: storeId.value }),
  ])
    .then(([p, s, a]) => {
      printers.value = p.data || [];
      speakers.value = s.data || [];
      announces.value = (a.data && a.data.data) || a.data || [];
    })
    .finally(() => {
      loading.value = false;
    });
}

function openPrinterEdit(row) {
  printerForm.id = row ? row.id : 0;
  printerForm.name = row ? row.name : '';
  printerForm.type = row ? row.type || 'cloud' : 'cloud';
  printerForm.device_addr = row ? row.device_addr || row.sn || '' : '';
  printerForm.station_code = row ? row.station_code || '' : '';
  printerForm.copies = row ? Number(row.copies || 1) : 1;
  printerForm.status = row ? Number(row.status) : 1;
  printerVisible.value = true;
}

function savePrinter() {
  cateringSavePrinterApi({ store_id: storeId.value, ...printerForm }).then(() => {
    proxy.$message.success('已保存');
    printerVisible.value = false;
    loadAll();
  });
}

function openSpeakerEdit(row) {
  speakerForm.id = row ? row.id : 0;
  speakerForm.name = row ? row.name : '';
  speakerForm.device_sn = row ? row.device_sn || '' : '';
  speakerForm.status = row ? Number(row.status) : 1;
  speakerVisible.value = true;
}

function saveSpeaker() {
  cateringSaveSpeakerApi({ store_id: storeId.value, ...speakerForm }).then(() => {
    proxy.$message.success('已保存');
    speakerVisible.value = false;
    loadAll();
  });
}

function testSpeaker(row) {
  cateringTestSpeakerApi(row.id).then(() => {
    proxy.$message.success('测试播报已下发');
  });
}

onMounted(() => {
  cateringStoresApi({}).then((res) => {
    stores.value = res.data || [];
    if (stores.value.length) storeId.value = stores.value[0].id;
    loadAll();
  });
});
</script>

<style scoped>
.mb15 {
  margin-bottom: 15px;
}
</style>
