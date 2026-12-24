<template>
  <div v-loading="loading">
    <div class="toolbar">
      <el-radio-group v-model="status" @change="load">
        <el-radio-button value="held">待接单</el-radio-button>
        <el-radio-button value="processing">制作中</el-radio-button>
        <el-radio-button value="ready">待取餐</el-radio-button>
      </el-radio-group>
      <el-button @click="load">刷新</el-button>
    </div>

    <el-row :gutter="12">
      <el-col :span="8" v-for="o in orders" :key="o.order_no" class="mb12">
        <el-card shadow="hover">
          <div class="d-head">
            <el-tag size="small" :type="o.source === 'platform' ? 'danger' : 'info'">
              {{ o.source === 'platform' ? '外卖' : orderTypeText(o.order_type) }}
            </el-tag>
            <span class="d-no">{{ o.order_no }}</span>
          </div>
          <div class="d-line">金额：¥{{ o.pay_price || o.total_price || '0.00' }}</div>
          <div class="d-line" v-if="o.remark">备注：{{ o.remark }}</div>
          <div class="d-actions">
            <el-button v-if="o.status === 'held'" size="small" type="primary" @click="accept(o)">接单</el-button>
            <el-button v-if="o.status === 'held'" size="small" @click="reject(o)">拒单</el-button>
            <el-button v-if="o.status === 'processing'" size="small" type="success" @click="ready(o)">出餐</el-button>
          </div>
        </el-card>
      </el-col>
    </el-row>
    <el-empty v-if="!orders.length && !loading" description="暂无订单" :image-size="80" />
  </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount, getCurrentInstance } from 'vue';
import { ElMessageBox } from 'element-plus';
import api from '../api';

const { proxy } = getCurrentInstance();
const emit = defineEmits(['changed']);

const loading = ref(false);
const status = ref('held');
const orders = ref([]);
let timer = null;

function orderTypeText(t) {
  return { dine_in: '堂食', takeaway: '自提', delivery: '外卖' }[t] || '订单';
}

function load() {
  loading.value = true;
  api.orders({ status: status.value })
    .then((res) => {
      const d = res.data || {};
      orders.value = (d.list || d.data || []).filter((o) => o.source === 'platform' || o.order_type === 'takeaway' || o.order_type === 'delivery');
    })
    .finally(() => {
      loading.value = false;
    });
}

function accept(o) {
  api.acceptOrder(o.order_no).then(() => {
    proxy.$message.success('已接单，小票已出');
    load();
    emit('changed');
  });
}

function reject(o) {
  ElMessageBox.prompt('拒单原因', '拒单', { inputPlaceholder: '如：食材估清' }).then(({ value }) => {
    api
      .voidItem(o.order_no, { item_id: 0, num: 0, reason: value || '商家拒单' })
      .catch(() => {})
      .finally(() => {
        proxy.$message.info('已记录拒单原因，请在平台侧同步拒单');
        load();
        emit('changed');
      });
  }).catch(() => {});
}

function ready(o) {
  api.readyOrder(o.order_no).then(() => {
    proxy.$message.success('已出餐');
    load();
    emit('changed');
  });
}

onMounted(() => {
  load();
  timer = setInterval(load, 30000);
});

onBeforeUnmount(() => {
  if (timer) clearInterval(timer);
});
</script>

<style scoped>
.toolbar {
  display: flex;
  gap: 10px;
  margin-bottom: 12px;
}
.mb12 {
  margin-bottom: 12px;
}
.d-head {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 8px;
}
.d-no {
  font-size: 12px;
  color: #909399;
}
.d-line {
  font-size: 13px;
  color: #606266;
  margin-bottom: 4px;
}
.d-actions {
  margin-top: 8px;
}
</style>
