<template>
  <div class="shift-view">
    <el-card shadow="never" class="mb12">
      <template #header>当前班次</template>
      <div v-if="shift && shift.id">
        <el-descriptions :column="3" border size="small">
          <el-descriptions-item label="班次号">{{ shift.shift_no || shift.id }}</el-descriptions-item>
          <el-descriptions-item label="备用金">¥{{ shift.opening_cash || '0.00' }}</el-descriptions-item>
          <el-descriptions-item label="开班时间">{{ formatTime(shift.open_time || shift.add_time) }}</el-descriptions-item>
          <el-descriptions-item label="收款合计">¥{{ (shift.summary && shift.summary.pay_amount) || '-' }}</el-descriptions-item>
          <el-descriptions-item label="现金应收">¥{{ shift.expected_cash || '-' }}</el-descriptions-item>
          <el-descriptions-item label="状态">{{ shift.status === 'open' ? '进行中' : '已交班' }}</el-descriptions-item>
        </el-descriptions>
      </div>
      <el-empty v-else description="当前未开班" :image-size="60" />
    </el-card>

    <el-row :gutter="12">
      <el-col :span="12">
        <el-card shadow="never">
          <template #header>开班</template>
          <el-form label-width="90px">
            <el-form-item label="备用金：">
              <el-input v-model="openForm.opening_cash" placeholder="如 200.00" style="width: 180px" />
            </el-form-item>
            <el-form-item>
              <el-button type="primary" :disabled="!!(shift && shift.id)" :loading="opening" @click="doOpen">开班</el-button>
            </el-form-item>
          </el-form>
        </el-card>
      </el-col>
      <el-col :span="12">
        <el-card shadow="never">
          <template #header>交班</template>
          <el-form label-width="90px">
            <el-form-item label="实点现金：">
              <el-input v-model="closeForm.counted_cash" placeholder="清点钱箱现金" style="width: 180px" />
            </el-form-item>
            <el-form-item label="备注：">
              <el-input v-model="closeForm.remark" style="width: 220px" />
            </el-form-item>
            <el-form-item>
              <el-button type="danger" :disabled="!(shift && shift.id)" :loading="closing" @click="doClose">交班结算</el-button>
            </el-form-item>
          </el-form>
        </el-card>
      </el-col>
    </el-row>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, getCurrentInstance } from 'vue';
import { ElMessageBox } from 'element-plus';
import api from '../api';

const { proxy } = getCurrentInstance();
const emit = defineEmits(['changed']);

const shift = ref(null);
const opening = ref(false);
const closing = ref(false);
const openForm = reactive({ opening_cash: '' });
const closeForm = reactive({ counted_cash: '', remark: '' });

function formatTime(ts) {
  if (!ts) return '-';
  return new Date(Number(ts) * 1000).toLocaleString('zh-CN', { hour12: false });
}

function load() {
  api.currentShift().then((res) => {
    shift.value = res.data || null;
  }).catch(() => {
    shift.value = null;
  });
}

function doOpen() {
  opening.value = true;
  api.openShift({ opening_cash: openForm.opening_cash || '0.00' })
    .then(() => {
      proxy.$message.success('已开班');
      load();
      emit('changed');
    })
    .finally(() => {
      opening.value = false;
    });
}

function doClose() {
  ElMessageBox.confirm('确认交班？交班后本班次不再收款。', '交班结算', { type: 'warning' }).then(() => {
    closing.value = true;
    api.closeShift({ shift_id: shift.value.id, counted_cash: closeForm.counted_cash || '0.00', remark: closeForm.remark })
      .then((res) => {
        const d = res.data || {};
        proxy.$message.success('已交班，现金差异 ¥' + (d.diff_amount || '0.00'));
        shift.value = null;
        load();
        emit('changed');
      })
      .finally(() => {
        closing.value = false;
      });
  }).catch(() => {});
}

onMounted(load);
</script>

<style scoped>
.mb12 {
  margin-bottom: 12px;
}
</style>
