<template>
  <div class="ivu-mt">
    <el-card :bordered="false" shadow="never">
      <el-form inline>
        <el-form-item label="门店：">
          <el-select v-model="storeId" placeholder="选择门店" style="width: 220px" @change="loadData">
            <el-option v-for="s in stores" :key="s.id" :label="s.name" :value="s.id" />
          </el-select>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :disabled="!storeId" @click="loadData">刷新</el-button>
        </el-form-item>
      </el-form>

      <el-table :data="shifts" v-loading="loading" row-key="id">
        <el-table-column label="班次" prop="shift_no" min-width="140" />
        <el-table-column label="收银员" width="110">
          <template #default="{ row }">{{ row.cashier_id || row.admin_id || '-' }}</template>
        </el-table-column>
        <el-table-column label="备用金" width="100">
          <template #default="{ row }">¥{{ row.opening_cash || '0.00' }}</template>
        </el-table-column>
        <el-table-column label="应收现金" width="110">
          <template #default="{ row }">¥{{ row.expected_cash || '0.00' }}</template>
        </el-table-column>
        <el-table-column label="实点现金" width="110">
          <template #default="{ row }">¥{{ row.counted_cash || '0.00' }}</template>
        </el-table-column>
        <el-table-column label="差异" width="100">
          <template #default="{ row }">
            <span :style="{ color: Number(row.diff_amount) === 0 ? '#67c23a' : '#f56c6c' }">¥{{ row.diff_amount || '0.00' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="90">
          <template #default="{ row }">
            <el-tag :type="row.status === 'open' ? 'warning' : 'success'" size="small">
              {{ row.status === 'open' ? '进行中' : '已交班' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="开班时间" width="160">
          <template #default="{ row }">{{ formatTime(row.open_time || row.add_time) }}</template>
        </el-table-column>
        <el-table-column label="交班时间" width="160">
          <template #default="{ row }">{{ row.close_time ? formatTime(row.close_time) : '-' }}</template>
        </el-table-column>
      </el-table>
    </el-card>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { cateringStoresApi, cateringShiftsApi } from '../../api';

const stores = ref([]);
const storeId = ref(0);
const shifts = ref([]);
const loading = ref(false);

function formatTime(ts) {
  if (!ts) return '-';
  return new Date(Number(ts) * 1000).toLocaleString('zh-CN', { hour12: false });
}

function loadData() {
  if (!storeId.value) return;
  loading.value = true;
  cateringShiftsApi({ store_id: storeId.value })
    .then((res) => {
      shifts.value = (res.data && res.data.data) || res.data || [];
    })
    .finally(() => {
      loading.value = false;
    });
}

onMounted(() => {
  cateringStoresApi({}).then((res) => {
    stores.value = res.data || [];
    if (stores.value.length) storeId.value = stores.value[0].id;
    loadData();
  });
});
</script>
