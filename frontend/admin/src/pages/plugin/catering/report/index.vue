<template>
  <div class="ivu-mt">
    <el-card :bordered="false" shadow="never">
      <el-form inline>
        <el-form-item label="门店：">
          <el-select v-model="storeId" placeholder="选择门店" style="width: 220px" @change="loadData">
            <el-option v-for="s in stores" :key="s.id" :label="s.name" :value="s.id" />
          </el-select>
        </el-form-item>
        <el-form-item label="营业日：">
          <el-date-picker v-model="businessDate" type="date" value-format="YYYYMMDD" placeholder="默认今天" @change="loadData" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :disabled="!storeId" @click="loadData">刷新</el-button>
        </el-form-item>
      </el-form>

      <div v-loading="loading">
        <el-row :gutter="16" class="mb15">
          <el-col :span="6">
            <el-card shadow="never"><div class="stat"><div class="num">¥{{ rt.pay_amount || '0.00' }}</div><div class="label">今日营收</div></div></el-card>
          </el-col>
          <el-col :span="6">
            <el-card shadow="never"><div class="stat"><div class="num">{{ rt.order_count || 0 }}</div><div class="label">订单数</div></div></el-card>
          </el-col>
          <el-col :span="6">
            <el-card shadow="never"><div class="stat"><div class="num">{{ rt.pending_accept || 0 }}</div><div class="label">待接单</div></div></el-card>
          </el-col>
          <el-col :span="6">
            <el-card shadow="never"><div class="stat"><div class="num">{{ rt.alert_count || 0 }}</div><div class="label">告警</div></div></el-card>
          </el-col>
        </el-row>

        <el-row :gutter="16" class="mb15">
          <el-col :span="12">
            <el-card shadow="never" header="收款构成">
              <el-table :data="payChannels" size="small">
                <el-table-column label="渠道" prop="channel">
                  <template #default="{ row }">{{ channelText(row.channel) }}</template>
                </el-table-column>
                <el-table-column label="笔数" prop="count" width="100" />
                <el-table-column label="金额" prop="amount" width="120" />
              </el-table>
            </el-card>
          </el-col>
          <el-col :span="12">
            <el-card shadow="never" header="订单类型分布">
              <el-table :data="orderTypes" size="small">
                <el-table-column label="类型" prop="order_type">
                  <template #default="{ row }">{{ orderTypeText(row.order_type) }}</template>
                </el-table-column>
                <el-table-column label="单数" prop="count" width="100" />
                <el-table-column label="金额" prop="amount" width="120" />
              </el-table>
            </el-card>
          </el-col>
        </el-row>
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { cateringStoresApi, cateringDashboardApi } from '../api';

const stores = ref([]);
const storeId = ref(0);
const businessDate = ref('');
const loading = ref(false);
const dashboard = ref({});

const rt = computed(() => dashboard.value.realtime || dashboard.value || {});
const payChannels = computed(() => dashboard.value.pay_channels || rt.value.pay_channels || []);
const orderTypes = computed(() => dashboard.value.order_types || rt.value.order_types || []);

function channelText(c) {
  return { cash: '现金', scan: '付款码', voucher: '团购券', yue: '余额' }[c] || c;
}

function orderTypeText(t) {
  return { dine_in: '堂食', takeaway: '自提', delivery: '外卖' }[t] || t || '其他';
}

function loadData() {
  if (!storeId.value) return;
  loading.value = true;
  cateringDashboardApi({ store_id: storeId.value, business_date: businessDate.value })
    .then((res) => {
      dashboard.value = res.data || {};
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

<style scoped>
.stat {
  text-align: center;
  padding: 10px 0;
}
.stat .num {
  font-size: 24px;
  font-weight: 600;
}
.stat .label {
  color: #909399;
  font-size: 13px;
  margin-top: 4px;
}
.mb15 {
  margin-bottom: 15px;
}
</style>
