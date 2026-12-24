<template>
  <div v-loading="loading">
    <div class="toolbar">
      <el-radio-group v-model="status" @change="load">
        <el-radio-button value="held">{{ i18nT('toAccept') }}</el-radio-button>
        <el-radio-button value="processing">{{ i18nT('preparing') }}</el-radio-button>
        <el-radio-button value="ready">{{ i18nT('readyPickup') }}</el-radio-button>
      </el-radio-group>
      <el-button @click="load">{{ i18nT('refresh') }}</el-button>
    </div>

    <el-row :gutter="12">
      <el-col :span="8" v-for="o in orders" :key="o.order_no" class="mb12">
        <el-card shadow="hover">
          <div class="d-head">
            <el-tag size="small" :type="o.source === 'platform' ? 'danger' : 'info'">
              {{ o.source === 'platform' ? i18nT('deliveryTag') : orderTypeText(o.order_type) }}
            </el-tag>
            <span class="d-no">{{ o.order_no }}</span>
          </div>
          <div class="d-line">{{ i18nT('amountLabel') }}¥{{ o.pay_price || o.total_price || '0.00' }}</div>
          <div class="d-line" v-if="o.remark">{{ i18nT('remarkLine') }}{{ o.remark }}</div>
          <div class="d-actions">
            <el-button v-if="o.status === 'held'" size="small" type="primary" @click="accept(o)">{{ i18nT('accept') }}</el-button>
            <el-button v-if="o.status === 'held'" size="small" @click="reject(o)">{{ i18nT('reject') }}</el-button>
            <el-button v-if="o.status === 'processing'" size="small" type="success" @click="ready(o)">{{ i18nT('serve') }}</el-button>
          </div>
        </el-card>
      </el-col>
    </el-row>
    <el-empty v-if="!orders.length && !loading" :description="i18nT('noOrders')" :image-size="80" />
  </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount, getCurrentInstance } from 'vue';
import { ElMessageBox } from 'element-plus';
import api from '../api';
import { t as i18nT } from '../i18n';

const { proxy } = getCurrentInstance();
const emit = defineEmits(['changed']);

const loading = ref(false);
const status = ref('held');
const orders = ref([]);
let timer = null;

function orderTypeText(tp) {
  return { dine_in: i18nT('dineIn'), takeaway: i18nT('pickupType'), delivery: i18nT('deliveryTag') }[tp] || i18nT('orderWord');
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
    proxy.$message.success(i18nT('acceptedOk') + ' · ' + i18nT('receiptSent'));
    load();
    emit('changed');
  });
}

function reject(o) {
  ElMessageBox.prompt(i18nT('rejectTitle'), i18nT('rejectTitle'), { inputPlaceholder: i18nT('rejectPlaceholder') }).then(({ value }) => {
    api
      .voidItem(o.order_no, { item_id: 0, num: 0, reason: value || i18nT('rejectByStore') })
      .catch(() => {})
      .finally(() => {
        proxy.$message.info(i18nT('rejectRecorded'));
        load();
        emit('changed');
      });
  }).catch(() => {});
}

function ready(o) {
  api.readyOrder(o.order_no).then(() => {
    proxy.$message.success(i18nT('servedOk'));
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
