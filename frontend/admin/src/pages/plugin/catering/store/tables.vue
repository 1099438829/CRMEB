<template>
  <div class="ivu-mt">
    <el-card :bordered="false" shadow="never">
      <el-form inline>
        <el-form-item label="门店：">
          <el-select v-model="storeId" placeholder="选择门店" style="width: 220px" @change="loadAll">
            <el-option v-for="s in stores" :key="s.id" :label="s.name" :value="s.id" />
          </el-select>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :disabled="!storeId" @click="openAreaEdit(null)">新增区域</el-button>
          <el-button type="primary" :disabled="!storeId" @click="openTableEdit(null)">新增桌台</el-button>
        </el-form-item>
      </el-form>

      <el-row :gutter="16" v-loading="loading">
        <el-col :span="5">
          <el-card shadow="never" header="区域">
            <div
              v-for="area in areas"
              :key="area.id"
              class="area-item"
              :class="{ active: areaFilter === area.id }"
              @click="areaFilter = area.id"
            >
              <span>{{ area.name }}</span>
              <span class="area-actions">
                <el-button text size="small" @click.stop="openAreaEdit(area)">编辑</el-button>
                <el-button text size="small" type="danger" @click.stop="removeArea(area)">删除</el-button>
              </span>
            </div>
            <div class="area-item" :class="{ active: areaFilter === 0 }" @click="areaFilter = 0">
              <span>全部区域</span>
            </div>
          </el-card>
        </el-col>
        <el-col :span="19">
          <el-row :gutter="12">
            <el-col :span="6" v-for="t in visibleTables" :key="t.id" class="mb12">
              <el-card shadow="hover" :body-style="{ padding: '12px' }">
                <div class="table-card">
                  <div class="table-name">{{ t.name }}</div>
                  <div class="table-meta">{{ t.seats }} 人 · {{ areaName(t.area_id) }}</div>
                  <el-tag :type="tableTagType(t.status)" size="small">{{ tableStatusText(t.status) }}</el-tag>
                  <div class="table-actions">
                    <el-button text size="small" @click="openTableEdit(t)">编辑</el-button>
                    <el-button text size="small" @click="resetQrcode(t)">换桌码</el-button>
                    <el-button v-if="t.status === 'occupied'" text size="small" type="danger" @click="closeTableSession(t)">清台</el-button>
                    <el-button v-if="t.status === 'dirty'" text size="small" type="success" @click="markCleaned(t)">清台完成</el-button>
                  </div>
                </div>
              </el-card>
            </el-col>
          </el-row>
        </el-col>
      </el-row>
    </el-card>

    <el-dialog v-model="areaVisible" :title="areaForm.id ? '编辑区域' : '新增区域'" width="420px" destroy-on-close>
      <el-form :model="areaForm" label-width="90px">
        <el-form-item label="名称："><el-input v-model="areaForm.name" /></el-form-item>
        <el-form-item label="排序："><el-input-number v-model="areaForm.sort" :min="0" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="areaVisible = false">取消</el-button>
        <el-button type="primary" @click="saveArea">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="tableVisible" :title="tableForm.id ? '编辑桌台' : '新增桌台'" width="460px" destroy-on-close>
      <el-form :model="tableForm" label-width="90px">
        <el-form-item label="区域：">
          <el-select v-model="tableForm.area_id" style="width: 200px">
            <el-option v-for="a in areas" :key="a.id" :label="a.name" :value="a.id" />
          </el-select>
        </el-form-item>
        <el-form-item label="桌名："><el-input v-model="tableForm.name" placeholder="如 A01" style="width: 200px" /></el-form-item>
        <el-form-item label="容纳人数："><el-input-number v-model="tableForm.seats" :min="1" :max="99" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="tableVisible = false">取消</el-button>
        <el-button type="danger" v-if="tableForm.id" @click="removeTable">删除</el-button>
        <el-button type="primary" @click="saveTable">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, getCurrentInstance } from 'vue';
import { useRoute } from 'vue-router';
import {
  cateringStoresApi, cateringAreasApi, cateringSaveAreaApi, cateringDeleteAreaApi,
  cateringTablesApi, cateringSaveTableApi, cateringDeleteTableApi, cateringResetQrcodeApi,
  cateringCloseSessionApi, cateringTableCleanedApi,
} from '../api';

const { proxy } = getCurrentInstance();
const route = useRoute();

const stores = ref([]);
const storeId = ref(Number(route.query.store_id) || 0);
const areas = ref([]);
const tables = ref([]);
const areaFilter = ref(0);
const loading = ref(false);

const areaVisible = ref(false);
const areaForm = reactive({ id: 0, name: '', sort: 0 });
const tableVisible = ref(false);
const tableForm = reactive({ id: 0, area_id: 0, name: '', seats: 4 });

const visibleTables = computed(() =>
  areaFilter.value ? tables.value.filter((t) => Number(t.area_id) === areaFilter.value) : tables.value
);

function areaName(id) {
  const a = areas.value.find((x) => Number(x.id) === Number(id));
  return a ? a.name : '未分区';
}

function tableStatusText(s) {
  return { free: '空闲', occupied: '就餐中', dirty: '待清台' }[s] || s || '空闲';
}

function tableTagType(s) {
  return { free: 'success', occupied: 'danger', dirty: 'warning' }[s] || 'info';
}

function loadAll() {
  if (!storeId.value) return;
  loading.value = true;
  Promise.all([
    cateringAreasApi({ store_id: storeId.value }),
    cateringTablesApi({ store_id: storeId.value }),
  ])
    .then(([a, t]) => {
      areas.value = a.data || [];
      tables.value = t.data || [];
    })
    .finally(() => {
      loading.value = false;
    });
}

function openAreaEdit(area) {
  areaForm.id = area ? area.id : 0;
  areaForm.name = area ? area.name : '';
  areaForm.sort = area ? Number(area.sort || 0) : 0;
  areaVisible.value = true;
}

function saveArea() {
  cateringSaveAreaApi({ store_id: storeId.value, ...areaForm }).then(() => {
    proxy.$message.success('已保存');
    areaVisible.value = false;
    loadAll();
  });
}

function removeArea(area) {
  proxy.$modal.confirm(`删除区域「${area.name}」？`).then(() => {
    cateringDeleteAreaApi(area.id, storeId.value).then(() => {
      proxy.$message.success('已删除');
      loadAll();
    });
  });
}

function openTableEdit(t) {
  tableForm.id = t ? t.id : 0;
  tableForm.area_id = t ? Number(t.area_id) : (areas.value[0] ? areas.value[0].id : 0);
  tableForm.name = t ? t.name : '';
  tableForm.seats = t ? Number(t.seats || 4) : 4;
  tableVisible.value = true;
}

function saveTable() {
  cateringSaveTableApi({ store_id: storeId.value, ...tableForm }).then(() => {
    proxy.$message.success('已保存');
    tableVisible.value = false;
    loadAll();
  });
}

function removeTable() {
  proxy.$modal.confirm(`删除桌台「${tableForm.name}」？`).then(() => {
    cateringDeleteTableApi(tableForm.id, storeId.value).then(() => {
      proxy.$message.success('已删除');
      tableVisible.value = false;
      loadAll();
    });
  });
}

function resetQrcode(t) {
  proxy.$modal.confirm(`更换「${t.name}」桌码？旧桌码立即失效。`).then(() => {
    cateringResetQrcodeApi(t.id).then(() => {
      proxy.$message.success('桌码已更换');
      loadAll();
    });
  });
}

function closeTableSession(t) {
  if (!t.session_id) {
    proxy.$message.warning('该桌无进行中的会话');
    return;
  }
  proxy.$modal.confirm(`确认「${t.name}」清台？`).then(() => {
    cateringCloseSessionApi(t.session_id).then(() => {
      proxy.$message.success('已清台');
      loadAll();
    });
  });
}

function markCleaned(t) {
  cateringTableCleanedApi(t.id).then(() => {
    proxy.$message.success('已标记清台完成');
    loadAll();
  });
}

onMounted(() => {
  cateringStoresApi({}).then((res) => {
    stores.value = res.data || [];
    if (!storeId.value && stores.value.length) storeId.value = stores.value[0].id;
    loadAll();
  });
});
</script>

<style scoped>
.area-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 10px;
  cursor: pointer;
  border-radius: 4px;
}
.area-item.active {
  background: #ecf5ff;
  color: #409eff;
}
.table-card {
  text-align: center;
}
.table-name {
  font-size: 16px;
  font-weight: 600;
}
.table-meta {
  color: #909399;
  font-size: 12px;
  margin: 4px 0 8px;
}
.table-actions {
  margin-top: 6px;
}
.mb12 {
  margin-bottom: 12px;
}
</style>
