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
        <el-tab-pane label="平台门店授权" name="shops">
          <div class="mb15">
            <el-button type="primary" :disabled="!storeId" @click="openShopEdit(null)">新增授权</el-button>
          </div>
          <el-table :data="shops" v-loading="loading" row-key="id">
            <el-table-column label="平台" width="130">
              <template #default="{ row }">{{ platformText(row.platform) }}</template>
            </el-table-column>
            <el-table-column label="平台门店ID" prop="platform_shop_id" min-width="140" />
            <el-table-column label="授权状态" width="110">
              <template #default="{ row }">
                <el-tag :type="row.auth_status === 'authorized' ? 'success' : 'warning'" size="small">
                  {{ row.auth_status === 'authorized' ? '已授权' : '未授权' }}
                </el-tag>
              </template>
            </el-table-column>
            <el-table-column label="自动接单" width="100">
              <template #default="{ row }">{{ Number(row.auto_accept) ? '开' : '关' }}</template>
            </el-table-column>
            <el-table-column label="每小时产能" width="110">
              <template #default="{ row }">{{ row.capacity_per_hour || '-' }}</template>
            </el-table-column>
            <el-table-column label="操作" width="180" fixed="right">
              <template #default="{ row }">
                <el-button type="primary" text @click="openShopEdit(row)">编辑</el-button>
                <el-button type="success" text @click="syncProducts(row)">同步商品</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane label="团购核销流水" name="vouchers">
          <el-table :data="vouchers" v-loading="loading" row-key="id">
            <el-table-column label="平台" width="120">
              <template #default="{ row }">{{ platformText(row.platform) }}</template>
            </el-table-column>
            <el-table-column label="券码" prop="voucher_code" min-width="150" />
            <el-table-column label="券名称" prop="voucher_title" min-width="140" />
            <el-table-column label="面额" width="100">
              <template #default="{ row }">¥{{ row.face_value }}</template>
            </el-table-column>
            <el-table-column label="状态" width="110">
              <template #default="{ row }">
                <el-tag :type="row.state === 'redeemed' ? 'success' : (row.state === 'reversed' ? 'info' : 'warning')" size="small">
                  {{ { redeemed: '已核销', reversed: '已冲正' }[row.state] || row.state }}
                </el-tag>
              </template>
            </el-table-column>
            <el-table-column label="核销时间" width="160">
              <template #default="{ row }">{{ formatTime(row.add_time) }}</template>
            </el-table-column>
            <el-table-column label="操作" width="100" fixed="right">
              <template #default="{ row }">
                <el-button v-if="row.state === 'redeemed'" type="danger" text @click="reverseVoucher(row)">冲正</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>
      </el-tabs>
    </el-card>

    <el-dialog v-model="shopVisible" :title="shopForm.id ? '编辑平台门店' : '新增平台门店'" width="520px" destroy-on-close>
      <el-form :model="shopForm" label-width="120px">
        <el-form-item label="平台：">
          <el-select v-model="shopForm.platform" style="width: 200px" :disabled="!!shopForm.id">
            <el-option v-for="p in platformOptions" :key="p.value" :label="p.label" :value="p.value" />
          </el-select>
        </el-form-item>
        <el-form-item label="平台门店ID："><el-input v-model="shopForm.platform_shop_id" /></el-form-item>
        <el-form-item label="平台门店名称："><el-input v-model="shopForm.platform_shop_name" /></el-form-item>
        <el-form-item label="AppKey："><el-input v-model="shopForm.app_key" /></el-form-item>
        <el-form-item label="AppSecret："><el-input v-model="shopForm.app_secret" show-password /></el-form-item>
        <el-form-item label="自动接单："><el-switch v-model="shopForm.auto_accept" :active-value="1" :inactive-value="0" /></el-form-item>
        <el-form-item label="每小时产能："><el-input-number v-model="shopForm.capacity_per_hour" :min="1" :max="999" /></el-form-item>
        <el-form-item label="启用："><el-switch v-model="shopForm.status" :active-value="1" :inactive-value="0" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="shopVisible = false">取消</el-button>
        <el-button type="primary" @click="saveShop">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, getCurrentInstance } from 'vue';
import {
  cateringStoresApi, cateringPlatformShopsApi, cateringSavePlatformShopApi,
  cateringSyncProductsApi, cateringVouchersApi, cateringReverseVoucherApi,
} from '../api';

const { proxy } = getCurrentInstance();

const platformOptions = [
  { label: '美团外卖', value: 'meituan' },
  { label: '淘宝闪购', value: 'taobao_flash' },
  { label: '京东秒送', value: 'jd_now' },
  { label: '抖音团购', value: 'douyin' },
  { label: '淘宝团购', value: 'taobao' },
  { label: '大众点评', value: 'dianping' },
];

const stores = ref([]);
const storeId = ref(0);
const activeTab = ref('shops');
const loading = ref(false);
const shops = ref([]);
const vouchers = ref([]);

const shopVisible = ref(false);
const shopForm = reactive({
  id: 0, platform: 'meituan', channel: 'delivery', platform_shop_id: '', platform_shop_name: '', app_key: '', app_secret: '',
  auto_accept: 0, capacity_per_hour: 30, status: 1,
});

function platformText(p) {
  const found = platformOptions.find((x) => x.value === p);
  return found ? found.label : p;
}

function formatTime(ts) {
  if (!ts) return '-';
  return new Date(Number(ts) * 1000).toLocaleString('zh-CN', { hour12: false });
}

function loadAll() {
  if (!storeId.value) return;
  loading.value = true;
  Promise.all([
    cateringPlatformShopsApi({ store_id: storeId.value }),
    cateringVouchersApi({ store_id: storeId.value }),
  ])
    .then(([s, v]) => {
      shops.value = (s.data && s.data.list) || s.data || [];
      vouchers.value = (v.data && (v.data.list || v.data.data)) || (Array.isArray(v.data) ? v.data : []) || [];
    })
    .finally(() => {
      loading.value = false;
    });
}

function openShopEdit(row) {
  shopForm.id = row ? row.id : 0;
  shopForm.platform = row ? row.platform : 'meituan';
  shopForm.channel = row ? row.channel || 'delivery' : 'delivery';
  shopForm.platform_shop_id = row ? row.platform_shop_id || '' : '';
  shopForm.platform_shop_name = row ? row.platform_shop_name || '' : '';
  shopForm.app_key = '';
  shopForm.app_secret = '';
  shopForm.auto_accept = row ? Number(row.auto_accept || 0) : 0;
  shopForm.capacity_per_hour = row ? Number(row.capacity_per_hour || 30) : 30;
  shopForm.status = row ? Number(row.status === undefined ? 1 : row.status) : 1;
  shopVisible.value = true;
}

function saveShop() {
  cateringSavePlatformShopApi({ store_id: storeId.value, ...shopForm }).then(() => {
    proxy.$message.success('已保存');
    shopVisible.value = false;
    loadAll();
  });
}

function syncProducts(row) {
  cateringSyncProductsApi({ store_id: storeId.value, platform: row.platform }).then(() => {
    proxy.$message.success('商品同步任务已执行');
  });
}

function reverseVoucher(row) {
  proxy.$modal.confirm(`冲正券码「${row.voucher_code}」？仅当日误核销可冲正。`).then(() => {
    cateringReverseVoucherApi({ store_id: storeId.value, id: row.id }).then(() => {
      proxy.$message.success('已冲正');
      loadAll();
    });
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
