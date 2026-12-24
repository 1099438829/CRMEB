<template>
  <div v-loading="loading">
    <div class="toolbar">
      <el-button type="primary" @click="openTakeaway">自提/外带订单</el-button>
      <el-button @click="load">刷新</el-button>
      <span class="legend">
        <el-tag size="small" type="success">空闲</el-tag>
        <el-tag size="small" type="danger">就餐中</el-tag>
        <el-tag size="small" type="warning">待清台</el-tag>
      </span>
    </div>
    <div class="table-grid">
      <div
        v-for="t in tables"
        :key="t.id"
        class="table-cell"
        :class="t.status || 'free'"
        @click="onTableClick(t)"
      >
        <div class="t-name">{{ t.name }}</div>
        <div class="t-status">{{ statusText(t.status) }}</div>
        <div class="t-amount" v-if="t.current_order && t.current_order.pay_price">¥{{ t.current_order.pay_price }}</div>
        <div class="t-actions" @click.stop>
          <el-button v-if="t.status === 'occupied' && t.session_id" size="small" text type="danger" @click="closeSession(t)">清台</el-button>
          <el-button v-if="t.status === 'dirty'" size="small" text type="success" @click="cleaned(t)">清台完成</el-button>
        </div>
      </div>
      <div v-if="!tables.length && !loading" class="empty">暂无桌台，请在 PC 后台维护区域与桌台</div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, getCurrentInstance } from 'vue';
import { ElMessageBox } from 'element-plus';
import api from '../api';

const { proxy } = getCurrentInstance();
const emit = defineEmits(['open-order']);

const loading = ref(false);
const tables = ref([]);

function statusText(s) {
  return { free: '空闲', occupied: '就餐中', dirty: '待清台' }[s] || '空闲';
}

function load() {
  loading.value = true;
  api.tables().then((res) => {
    tables.value = res.data || [];
  }).finally(() => {
    loading.value = false;
  });
}

function onTableClick(t) {
  if (t.status === 'dirty') {
    proxy.$message.warning('该桌待清台');
    return;
  }
  if (t.current_order && t.current_order.order_no) {
    emit('open-order', { order_no: t.current_order.order_no, table_no: t.name, status: t.current_order.status, session_id: t.session_id });
    return;
  }
  // 开台并进入点单（堂食）
  ElMessageBox.confirm(`开台「${t.name}」并开始点单？`, '开台', { type: 'info' }).then(() => {
    api.createOrder({ order_type: 'dine_in', session_id: t.session_id || 0, table_no: t.name, items: [], allow_empty: 1 }).then((res) => {
      const orderNo = res.data && res.data.order_no;
      emit('open-order', { order_no: orderNo, table_no: t.name, status: 'processing', session_id: t.session_id });
      load();
    });
  }).catch(() => {});
}

function openTakeaway() {
  api.createOrder({ order_type: 'takeaway', items: [], held: 0, allow_empty: 1, table_no: '自提' }).then((res) => {
    const orderNo = res.data && res.data.order_no;
    emit('open-order', { order_no: orderNo, table_no: '自提', status: 'processing' });
  });
}

function closeSession(t) {
  proxy.$modal.confirm(`确认「${t.name}」清台？`).then(() => {
    // 清台走后台门店接口
    import('axios').then(({ default: axios }) => {
      const terminal = JSON.parse(localStorage.getItem('catering_pos_terminal') || '{}');
      const server = (terminal.server || '').replace(/\/+$/, '');
      axios.post((server || '') + `/adminapi/catering/sessions/${t.session_id}/close`, {}, {
        headers: { 'Authori-zation': 'Bearer ' + (terminal.token || '') },
      }).then(() => {
        proxy.$message.success('已清台');
        load();
      });
    });
  });
}

function cleaned(t) {
  import('axios').then(({ default: axios }) => {
    const terminal = JSON.parse(localStorage.getItem('catering_pos_terminal') || '{}');
    const server = (terminal.server || '').replace(/\/+$/, '');
    axios.post((server || '') + `/adminapi/catering/tables/${t.id}/cleaned`, {}, {
      headers: { 'Authori-zation': 'Bearer ' + (terminal.token || '') },
    }).then(() => {
      proxy.$message.success('已标记');
      load();
    });
  });
}

onMounted(() => {
  load();
});
</script>

<style scoped>
.toolbar {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 12px;
}
.legend {
  margin-left: auto;
  display: flex;
  gap: 6px;
}
.table-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}
.table-cell {
  width: 150px;
  border-radius: 10px;
  padding: 16px 10px;
  text-align: center;
  cursor: pointer;
  background: #fff;
  border: 2px solid #67c23a;
}
.table-cell.occupied {
  border-color: #f56c6c;
  background: #fef0f0;
}
.table-cell.dirty {
  border-color: #e6a23c;
  background: #fdf6ec;
}
.t-name {
  font-size: 18px;
  font-weight: 600;
}
.t-status {
  font-size: 12px;
  color: #909399;
  margin-top: 4px;
}
.t-amount {
  color: #f56c6c;
  margin-top: 4px;
}
.t-actions {
  margin-top: 6px;
}
.empty {
  width: 100%;
  text-align: center;
  color: #909399;
  padding: 60px 0;
}
</style>
