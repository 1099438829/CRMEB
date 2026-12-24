<template>
  <div v-loading="loading">
    <div class="toolbar">
      <el-button type="primary" @click="load">刷新</el-button>
      <span class="tip">打印失败任务在此重试；补打在点单页按订单操作。</span>
    </div>
    <el-table :data="jobs" row-key="id">
      <el-table-column label="任务ID" prop="id" width="90" />
      <el-table-column label="订单号" prop="order_no" min-width="150" />
      <el-table-column label="类型" width="110">
        <template #default="{ row }">{{ jobTypeText(row.job_type || row.type) }}</template>
      </el-table-column>
      <el-table-column label="状态" width="100">
        <template #default="{ row }">
          <el-tag size="small" :type="row.state === 'failed' || row.status === 'failed' ? 'danger' : 'warning'">
            {{ { failed: '失败', pending: '待打印', printing: '打印中' }[row.state || row.status] || (row.state || row.status) }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="错误" min-width="160">
        <template #default="{ row }">{{ row.last_error || row.error || '-' }}</template>
      </el-table-column>
      <el-table-column label="时间" width="160">
        <template #default="{ row }">{{ formatTime(row.add_time) }}</template>
      </el-table-column>
      <el-table-column label="操作" width="100" fixed="right">
        <template #default="{ row }">
          <el-button size="small" type="primary" text @click="retry(row)">重试</el-button>
        </template>
      </el-table-column>
    </el-table>
    <el-empty v-if="!jobs.length && !loading" description="无打印异常" :image-size="80" />
  </div>
</template>

<script setup>
import { ref, onMounted, getCurrentInstance } from 'vue';
import api from '../api';

const { proxy } = getCurrentInstance();
const loading = ref(false);
const jobs = ref([]);

function jobTypeText(t) {
  return { kitchen: '后厨单', checkout: '结账小票', void: '退菜单', reprint: '补打' }[t] || t || '小票';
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
    proxy.$message.success('已重新入队');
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
