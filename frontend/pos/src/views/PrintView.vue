<template>
  <div v-loading="loading">
    <div class="toolbar">
      <el-button type="primary" @click="load">{{ i18nT('refresh') }}</el-button>
      <span class="tip">{{ i18nT('printTip') }}</span>
    </div>
    <el-table :data="jobs" row-key="id">
      <el-table-column :label="i18nT('jobId')" prop="id" width="90" />
      <el-table-column :label="i18nT('orderNoCol')" prop="order_no" min-width="150" />
      <el-table-column :label="i18nT('typeCol')" width="110">
        <template #default="{ row }">{{ jobTypeText(row.job_type || row.type) }}</template>
      </el-table-column>
      <el-table-column :label="i18nT('statusCol')" width="110">
        <template #default="{ row }">
          <el-tag size="small" :type="row.state === 'failed' || row.status === 'failed' ? 'danger' : 'warning'">
            {{ payStateText(row.state || row.status) }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column :label="i18nT('errorCol')" min-width="160">
        <template #default="{ row }">{{ row.last_error || row.error || '-' }}</template>
      </el-table-column>
      <el-table-column :label="i18nT('timeCol')" width="160">
        <template #default="{ row }">{{ formatTime(row.add_time) }}</template>
      </el-table-column>
      <el-table-column :label="i18nT('actionsCol')" width="100" fixed="right">
        <template #default="{ row }">
          <el-button size="small" type="primary" text @click="retry(row)">{{ i18nT('retry') }}</el-button>
        </template>
      </el-table-column>
    </el-table>
    <el-empty v-if="!jobs.length && !loading" :description="i18nT('noPrintIssues')" :image-size="80" />
  </div>
</template>

<script setup>
import { ref, onMounted, getCurrentInstance } from 'vue';
import api from '../api';
import { t as i18nT } from '../i18n';

const { proxy } = getCurrentInstance();
const loading = ref(false);
const jobs = ref([]);

function payStateText(st) {
  return { failed: i18nT('payFailed'), pending: i18nT('pendingPrint'), printing: i18nT('printingState') }[st] || st;
}

function jobTypeText(t) {
  return { kitchen: i18nT('kitchenJob'), checkout: i18nT('checkoutJob'), void: i18nT('voidJob'), reprint: i18nT('reprintJob') }[t] || t || i18nT('receiptJob');
}

function formatTime(ts) {
  if (!ts) return '-';
  return new Date(Number(ts) * 1000).toLocaleString('zh-CN', { hour12: false });
}

function load() {
  loading.value = true;
  api.printJobs()
    .then((res) => {
      jobs.value = res.data || [];
    })
    .finally(() => {
      loading.value = false;
    });
}

function retry(row) {
  api.retryPrint(row.id).then(() => {
    proxy.$message.success(i18nT('requeued'));
    load();
  });
}

onMounted(load);
</script>

<style scoped>
.toolbar {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 12px;
}
.tip {
  color: #909399;
  font-size: 12px;
}
</style>
