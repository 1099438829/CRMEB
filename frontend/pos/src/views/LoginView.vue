<template>
  <div class="login-wrap">
    <el-card class="login-card">
      <h2 class="title">POS 终端绑定</h2>
      <el-form :model="form" label-width="100px">
        <el-form-item label="服务器地址：">
          <el-input v-model="form.server" placeholder="留空使用当前地址，如 https://shop.example.com" />
        </el-form-item>
        <el-form-item label="后台令牌：">
          <el-input v-model="form.token" type="password" show-password placeholder="管理员登录令牌（Bearer）" />
        </el-form-item>
        <el-form-item label="门店ID：">
          <el-input-number v-model="form.store_id" :min="1" />
        </el-form-item>
        <el-form-item label="终端编号：">
          <el-input-number v-model="form.terminal_id" :min="0" />
        </el-form-item>
        <el-form-item label="门店名称：">
          <el-input v-model="form.store_name" placeholder="显示用，可留空" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :loading="checking" style="width: 100%" @click="bind">绑定并进入</el-button>
        </el-form-item>
      </el-form>
      <div class="tip">令牌获取：PC 后台登录后从请求头 Authori-zation 复制；终端绑定后端到端校验门店范围。</div>
    </el-card>
  </div>
</template>

<script setup>
import { reactive, ref, getCurrentInstance } from 'vue';
import axios from 'axios';
import { getTerminal, setTerminal } from '../api';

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
    proxy.$message.warning('请填写令牌与门店ID');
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
        proxy.$message.error(d.msg || '绑定失败：令牌或门店无效');
        return;
      }
      setTerminal({ ...form, server });
      proxy.$message.success('绑定成功');
      emit('ready');
    })
    .catch((e) => {
      proxy.$message.error('连接失败：' + (e.message || '网络错误'));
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
