<template>
  <div class="ivu-mt">
    <el-card :bordered="false" shadow="never">
      <el-form inline>
        <el-form-item label="门店：">
          <el-select v-model="storeId" placeholder="选择门店" style="width: 220px" @change="loadMenu">
            <el-option v-for="s in stores" :key="s.id" :label="s.name" :value="s.id" />
          </el-select>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :disabled="!storeId" @click="stationVisible = true">新增档口</el-button>
          <el-button type="primary" :disabled="!storeId" @click="groupVisible = true">新增口味组</el-button>
        </el-form-item>
      </el-form>

      <el-table :data="dishes" v-loading="loading" row-key="product_id">
        <el-table-column label="菜品" min-width="180">
          <template #default="{ row }">{{ row.store_name || row.product_name || ('商品#' + row.product_id) }}</template>
        </el-table-column>
        <el-table-column label="规格码" min-width="120">
          <template #default="{ row }">{{ row.sku_unique || row.unique_code || '-' }}</template>
        </el-table-column>
        <el-table-column label="餐饮属性" width="220">
          <template #default="{ row }">
            <el-tag v-if="row.dish_ext && row.dish_ext.status === 'off'" size="small" type="info" class="mr5">停售</el-tag>
            <el-tag v-if="row.dish_ext && Number(row.dish_ext.track_stock)" size="small" type="warning" class="mr5">跟踪库存</el-tag>
            <span v-if="row.dish_ext && row.dish_ext.station_code">档口：{{ row.dish_ext.station_code }}</span>
            <span v-if="!row.dish_ext">未设置</span>
          </template>
        </el-table-column>
        <el-table-column label="估清状态" width="160">
          <template #default="{ row }">
            <el-tag v-if="row.soldout" size="small" type="warning">
              已估清<span v-if="row.remain_num > 0">（剩 {{ row.remain_num }}）</span>
            </el-tag>
            <el-tag v-else size="small" type="success">供应中</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="220" fixed="right">
          <template #default="{ row }">
            <el-button type="primary" text @click="openExtEdit(row)">餐饮属性</el-button>
            <el-button v-if="!row.soldout" type="warning" text @click="openSoldout(row, 0)">估清</el-button>
            <el-button v-else type="success" text @click="restoreSoldout(row)">恢复供应</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-dialog v-model="extVisible" title="菜品餐饮属性" width="460px" destroy-on-close>
      <el-form :model="extForm" label-width="110px">
        <el-form-item label="菜品："><span>{{ extForm.product_name }}</span></el-form-item>
        <el-form-item label="档口：">
          <el-select v-model="extForm.station_code" clearable style="width: 200px">
            <el-option v-for="s in stations" :key="s.station_code" :label="s.name || s.station_code" :value="s.station_code" />
          </el-select>
        </el-form-item>
        <el-form-item label="上架状态：">
          <el-radio-group v-model="extForm.status">
            <el-radio value="on">上架</el-radio>
            <el-radio value="off">停售</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item label="跟踪库存：">
          <el-switch v-model="extForm.track_stock" :active-value="1" :inactive-value="0" />
        </el-form-item>
        <el-form-item label="排序："><el-input-number v-model="extForm.sort" :min="0" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="extVisible = false">取消</el-button>
        <el-button type="primary" @click="saveExt">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="soldoutVisible" title="估清设置" width="420px" destroy-on-close>
      <el-form label-width="110px">
        <el-form-item label="菜品："><span>{{ soldoutForm.product_name }}</span></el-form-item>
        <el-form-item label="剩余数量：">
          <el-input-number v-model="soldoutForm.remain_num" :min="0" />
          <div class="tip">0 = 售罄停售；恢复供应请在列表点「恢复供应」</div>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="soldoutVisible = false">取消</el-button>
        <el-button type="primary" @click="saveSoldout">确定</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="stationVisible" title="新增档口" width="420px" destroy-on-close>
      <el-form :model="stationForm" label-width="90px">
        <el-form-item label="编码："><el-input v-model="stationForm.station_code" placeholder="kitchen/bar/grill" /></el-form-item>
        <el-form-item label="名称："><el-input v-model="stationForm.name" placeholder="如 热菜间" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="stationVisible = false">取消</el-button>
        <el-button type="primary" @click="saveStation">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="groupVisible" title="新增口味组" width="520px" destroy-on-close>
      <el-form :model="groupForm" label-width="90px">
        <el-form-item label="组名："><el-input v-model="groupForm.name" placeholder="如 辣度" /></el-form-item>
        <el-form-item label="必选："><el-switch v-model="groupForm.is_required" :active-value="1" :inactive-value="0" /></el-form-item>
        <el-form-item label="多选："><el-switch v-model="groupForm.is_multi" :active-value="1" :inactive-value="0" /></el-form-item>
        <el-form-item label="选项：">
          <el-input v-model="groupForm.options_text" type="textarea" :rows="4" placeholder="每行一个选项，格式：名称|加价，如 微辣|0" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="groupVisible = false">取消</el-button>
        <el-button type="primary" @click="saveGroup">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, getCurrentInstance } from 'vue';
import {
  cateringStoresApi, cateringMenuApi, cateringSaveDishExtApi,
  cateringSoldoutApi, cateringSaveStationApi, cateringSaveOptionGroupApi,
} from '../../api';

const { proxy } = getCurrentInstance();

const stores = ref([]);
const storeId = ref(0);
const dishes = ref([]);
const stations = ref([]);
const loading = ref(false);

const extVisible = ref(false);
const extForm = reactive({ product_id: 0, product_name: '', station_code: '', status: 'on', track_stock: 0, sort: 0 });
const soldoutVisible = ref(false);
const soldoutForm = reactive({ product_id: 0, product_name: '', remain_num: 0 });
const stationVisible = ref(false);
const stationForm = reactive({ station_code: '', name: '' });
const groupVisible = ref(false);
const groupForm = reactive({ name: '', is_required: 0, is_multi: 0, options_text: '' });

function loadMenu() {
  if (!storeId.value) return;
  loading.value = true;
  cateringMenuApi({ store_id: storeId.value })
    .then((res) => {
      const d = res.data || {};
      dishes.value = d.dishes || d.list || [];
      stations.value = d.stations || [];
    })
    .finally(() => {
      loading.value = false;
    });
}

function openExtEdit(row) {
  const ext = row.dish_ext || {};
  extForm.product_id = row.product_id;
  extForm.product_name = row.store_name || row.product_name || '';
  extForm.station_code = ext.station_code || '';
  extForm.status = ext.status === 'off' ? 'off' : 'on';
  extForm.track_stock = Number(ext.track_stock || 0);
  extForm.sort = Number(ext.sort || 0);
  extVisible.value = true;
}

function saveExt() {
  cateringSaveDishExtApi({ store_id: storeId.value, ...extForm }).then(() => {
    proxy.$message.success('已保存');
    extVisible.value = false;
    loadMenu();
  });
}

function openSoldout(row, remain) {
  soldoutForm.product_id = row.product_id;
  soldoutForm.product_name = row.store_name || row.product_name || '';
  soldoutForm.remain_num = remain;
  soldoutVisible.value = true;
}

function saveSoldout() {
  cateringSoldoutApi({
    store_id: storeId.value,
    product_id: soldoutForm.product_id,
    remain_num: soldoutForm.remain_num,
  }).then(() => {
    proxy.$message.success('已生效');
    soldoutVisible.value = false;
    loadMenu();
  });
}

function restoreSoldout(row) {
  cateringSoldoutApi({
    store_id: storeId.value,
    product_id: row.product_id,
    remain_num: -1,
  }).then(() => {
    proxy.$message.success('已恢复供应');
    loadMenu();
  });
}

function saveStation() {
  cateringSaveStationApi({ store_id: storeId.value, ...stationForm }).then(() => {
    proxy.$message.success('档口已保存');
    stationVisible.value = false;
    loadMenu();
  });
}

function saveGroup() {
  const options = groupForm.options_text
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line, idx) => {
      const [name, price] = line.split('|');
      return { name: (name || '').trim(), price: Number(price || 0), sort: idx };
    });
  cateringSaveOptionGroupApi({
    store_id: storeId.value,
    name: groupForm.name,
    is_required: groupForm.is_required,
    is_multi: groupForm.is_multi,
    options,
  }).then(() => {
    proxy.$message.success('口味组已保存');
    groupVisible.value = false;
  });
}

onMounted(() => {
  cateringStoresApi({}).then((res) => {
    stores.value = res.data || [];
    if (stores.value.length) storeId.value = stores.value[0].id;
    loadMenu();
  });
});
</script>

<style scoped>
.mr5 {
  margin-right: 5px;
}
.tip {
  color: #909399;
  font-size: 12px;
}
</style>
