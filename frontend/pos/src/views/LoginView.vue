<template>
  <div class="login-wrap">
    <el-card class="login-card">
      <h2 class="title">{{ t('bindTitle') }}</h2>
      <el-form :model="form" label-width="100px">
        <el-form-item :label="t('serverAddr')">
          <el-input v-model="form.server" :placeholder="t('serverHint')" />
        </el-form-item>
        <el-form-item :label="t('adminToken')">
          <el-input v-model="form.token" type="password" show-password :placeholder="t('tokenHint')" />
        </el-form-item>
        <el-form-item :label="t('storeId')">
          <el-input-number v-model="form.store_id" :min="1" />
        </el-form-item>
        <el-form-item :label="t('terminalNo')">
          <el-input-number v-model="form.terminal_id" :min="0" />
        </el-form-item>
        <el-form-item :label="t('storeName')">
          <el-input v-model="form.store_name" :placeholder="t('storeNameHint')" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :loading="checking" style="width: 100%" @click="bind">{{ t('bindEnter') }}</el-button>
        </el-form-item>
      </el-form>
      <div class="tip">{{ t('tokenTip') }}</div>
    </el-card>
  </div>
</template>

<script setup>
import { reactive, ref, getCurrentInstance } from 'vue';
import axios from 'axios';
import { getTerminal, setTerminal } from '../api';
import { t } from '../i18n';

const { proxy } = getCurrentInstance();
const emit = defineEmits(['ready']);

const form = reactive({
  server: '',
  token: '',
  store_id: 1,
  terminal_id: 0,
  store_name: '',
  ...getTerminal(),
});
const checking = ref(false);

function bind() {
  if (!form.token || !form.store_id) {
    proxy.$message.warning(t('needToken'));
    return;
  }
  checking.value = true;
  const server = (form.server || '').replace(/\/+$/, '');
  axios
    .get((server || '') + '/adminapi/catering/pos/tables', {
      params: { store_id: form.store_id },
      headers: { 'Authori-zation': 'Bearer ' + form.token },
      timeout: 15000,
    })
    .then((res) => {
      const d = res.data;
      if (d && d.status !== undefined && Number(d.status) !== 200) {
        proxy.$message.error(d.msg || t('bindFail'));
        return;
      }
      setTerminal({ ...form, server });
      proxy.$message.success(t('bindOk'));
      emit('ready');
    })
    .catch((e) => {
      proxy.$message.error(t('connFail') + (e.message || 'network error'));
    })
    .finally(() => {
      checking.value = false;
    });
}
</script>

<style scoped>
.login-wrap {
  height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #f0f2f5;
}
.login-card {
  width: 460px;
}
.title {
  text-align: center;
  margin: 8px 0 20px;
}
.tip {
  color: #909399;
  font-size: 12px;
  line-height: 1.6;
}
</style>
