<template>
  <div class="ivu-mt">
    <el-card :bordered="false" shadow="never">
      <el-form inline>
        <el-form-item label="门店搜索：">
          <el-input v-model="keyword" placeholder="门店名称/简介" clearable @keyup.enter="loadStores" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="loadStores">查询</el-button>
        </el-form-item>
      </el-form>

      <el-table :data="stores" v-loading="loading" row-key="id">
        <el-table-column label="门店ID" prop="id" width="90" />
        <el-table-column label="门店名称" prop="name" min-width="160" />
        <el-table-column label="堂食付款方式" width="130">
          <template #default="{ row }">
            {{ (row.catering && row.catering.dine_pay_mode === 'prepay') ? '先付后吃' : '吃完付款' }}
          </template>
        </el-table-column>
        <el-table-column label="开台方式" width="110">
          <template #default="{ row }">
            {{ (row.catering && row.catering.open_mode === 'self') ? '顾客扫码' : '店员开台' }}
          </template>
        </el-table-column>
        <el-table-column label="扫码需确认" width="110">
          <template #default="{ row }">
            <el-tag v-if="!row.catering || row.catering.round_confirm" size="small" type="warning">是</el-tag>
            <el-tag v-else size="small" type="success">否</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="自提自动接单" width="120">
          <template #default="{ row }">
            {{ (row.catering && row.catering.auto_accept) ? '开' : '关' }}
          </template>
        </el-table-column>
        <el-table-column label="营业日切换" width="110">
          <template #default="{ row }">{{ (row.catering && row.catering.day_cutoff) || '04:00' }}</template>
        </el-table-column>
        <el-table-column label="操作" width="220" fixed="right">
          <template #default="{ row }">
            <el-button type="primary" text @click="openEdit(row)">餐饮设置</el-button>
            <el-button type="primary" text @click="goTables(row)">区域桌台</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-dialog v-model="editVisible" title="门店餐饮设置" width="520px" destroy-on-close>
      <el-form :model="form" label-width="130px">
        <el-form-item label="门店："><span>{{ form.store_name }}</span></el-form-item>
        <el-form-item label="堂食付款方式：">
          <el-radio-group v-model="form.dine_pay_mode">
            <el-radio value="postpay">吃完付款</el-radio>
            <el-radio value="prepay">先付后吃</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item label="开台方式：">
          <el-radio-group v-model="form.open_mode">
            <el-radio value="staff">店员开台</el-radio>
            <el-radio value="self">顾客扫码开台</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item label="扫码点餐需确认：">
          <el-switch v-model="form.round_confirm" :active-value="1" :inactive-value="0" />
        </el-form-item>
        <el-form-item label="自提自动接单：">
          <el-switch v-model="form.auto_accept" :active-value="1" :inactive-value="0" />
        </el-form-item>
        <el-form-item label="营业日切换时间：">
          <el-input v-model="form.day_cutoff" placeholder="04:00" style="width: 140px" />
        </el-form-item>
        <el-form-item label="自提未支付取消：">
          <el-input-number v-model="form.pay_timeout_min" :min="1" :max="1440" />
          <span class="ml5">分钟</span>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="editVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="saveEdit">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, getCurrentInstance } from 'vue';
import { useRouter } from 'vue-router';
import { cateringStoresApi, cateringSaveStoreApi } from '../api';

const { proxy } = getCurrentInstance();
const router = useRouter();

const keyword = ref('');
const stores = ref([]);
const loading = ref(false);
const editVisible = ref(false);
const saving = ref(false);
const form = reactive({
  store_id: 0,
  store_name: '',
  dine_pay_mode: 'postpay',
  open_mode: 'staff',
  round_confirm: 1,
  auto_accept: 0,
  day_cutoff: '04:00',
  pay_timeout_min: 15,
});

function loadStores() {
  loading.value = true;
  cateringStoresApi({ keyword: keyword.value })
    .then((res) => {
      stores.value = res.data || [];
    })
    .finally(() => {
      loading.value = false;
    });
}

function openEdit(row) {
  const c = row.catering || {};
  form.store_id = row.id;
  form.store_name = row.name;
  form.dine_pay_mode = c.dine_pay_mode || 'postpay';
  form.open_mode = c.open_mode || 'staff';
  form.round_confirm = c.round_confirm === undefined ? 1 : Number(c.round_confirm);
  form.auto_accept = Number(c.auto_accept || 0);
  form.day_cutoff = c.day_cutoff || '04:00';
  form.pay_timeout_min = Number(c.pay_timeout_min || 15);
  editVisible.value = true;
}

function saveEdit() {
  saving.value = true;
  cateringSaveStoreApi({ ...form })
    .then(() => {
      proxy.$message.success('保存成功');
      editVisible.value = false;
      loadStores();
    })
    .finally(() => {
      saving.value = false;
    });
}

function goTables(row) {
  router.push({ path: '/admin/catering/tables', query: { store_id: row.id } });
}

onMounted(loadStores);
</script>

<style scoped>
.ml5 {
  margin-left: 5px;
}
</style>
