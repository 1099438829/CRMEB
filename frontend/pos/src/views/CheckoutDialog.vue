<template>
  <el-dialog :model-value="modelValue" title="结账" width="640px" @close="close" destroy-on-close>
    <div v-loading="loading">
      <el-descriptions :column="2" border size="small" class="mb12">
        <el-descriptions-item label="订单号">{{ info.order_no }}</el-descriptions-item>
        <el-descriptions-item label="订单总额">¥{{ info.total_price }}</el-descriptions-item>
        <el-descriptions-item label="优惠">¥{{ info.coupon_price }}</el-descriptions-item>
        <el-descriptions-item label="应收">
          <span class="payable">¥{{ info.payable }}</span>
        </el-descriptions-item>
        <el-descriptions-item label="已收">¥{{ info.paid }}</el-descriptions-item>
        <el-descriptions-item label="待收">
          <span class="remain">¥{{ info.remaining }}</span>
        </el-descriptions-item>
      </el-descriptions>

      <!-- 收款 -->
      <el-form inline>
        <el-form-item label="支付方式：">
          <el-radio-group v-model="payForm.channel">
            <el-radio-button value="cash">现金</el-radio-button>
            <el-radio-button value="scan">付款码</el-radio-button>
            <el-radio-button value="voucher">团购券</el-radio-button>
          </el-radio-group>
        </el-form-item>
        <el-form-item label="金额：">
          <el-input v-model="payForm.amount" style="width: 120px" />
        </el-form-item>
      </el-form>
      <el-form inline v-if="payForm.channel === 'cash'">
        <el-form-item label="收现：">
          <el-input v-model="payForm.tendered" style="width: 120px" placeholder="默认同金额" />
        </el-form-item>
      </el-form>
      <el-form inline v-if="payForm.channel === 'scan'">
        <el-form-item label="付款码：">
          <el-input v-model="payForm.auth_code" style="width: 260px" placeholder="顾客付款码/二维码内容" />
        </el-form-item>
      </el-form>
      <el-form inline v-if="payForm.channel === 'voucher'">
        <el-form-item label="券平台：">
          <el-select v-model="payForm.voucher_platform" style="width: 140px" placeholder="必选">
            <el-option label="抖音团购" value="douyin" />
            <el-option label="淘宝团购" value="taobao" />
            <el-option label="大众点评" value="dianping" />
          </el-select>
        </el-form-item>
        <el-form-item label="券码：">
          <el-input v-model="payForm.voucher_code" style="width: 200px" placeholder="团购券码" />
          <el-button class="ml8" @click="queryVoucher">查券</el-button>
          <el-button type="primary" @click="redeemVoucher">核销并抵扣</el-button>
        </el-form-item>
      </el-form>

      <div class="mb12">
        <el-button type="primary" :loading="paying" :disabled="settled" @click="doPay">收款</el-button>
        <el-button :disabled="settled" @click="cancelCheckout">取消结账</el-button>
        <el-button type="danger" plain @click="refundVisible = true">退款</el-button>
      </div>

      <!-- 分笔记录 -->
      <el-table :data="payments" size="small" v-if="payments.length">
        <el-table-column label="分笔号" prop="payment_no" min-width="140" />
        <el-table-column label="渠道" width="90">
          <template #default="{ row }">{{ { cash: '现金', scan: '付款码', voucher: '团购券', yue: '余额' }[row.channel] || row.channel }}</template>
        </el-table-column>
        <el-table-column label="金额" prop="amount" width="90" />
        <el-table-column label="状态" width="100">
          <template #default="{ row }">
            <el-tag size="small" :type="row.status === 'success' ? 'success' : (row.status === 'failed' ? 'danger' : 'warning')">
              {{ { success: '成功', paying: '处理中', failed: '失败', unknown: '未知', closed: '已关闭' }[row.status] || row.status }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="120">
          <template #default="{ row }">
            <el-button v-if="row.status === 'paying' || row.status === 'unknown'" size="small" text @click="syncPayment(row)">查单</el-button>
            <el-button v-if="row.status === 'paying'" size="small" text type="danger" @click="closePayment(row)">撤销</el-button>
          </template>
        </el-table-column>
      </el-table>

      <el-alert v-if="settled" type="success" title="已收齐，订单完成" :closable="false" class="mt12" />
    </div>

    <el-dialog v-model="refundVisible" title="退款" width="420px" append-to-body destroy-on-close>
      <el-form label-width="90px">
        <el-form-item label="退款金额："><el-input v-model="refundForm.amount" /></el-form-item>
        <el-form-item label="原因："><el-input v-model="refundForm.reason" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="refundVisible = false">取消</el-button>
        <el-button type="danger" :loading="refunding" @click="doRefund">确认退款</el-button>
      </template>
    </el-dialog>
  </el-dialog>
</template>

<script setup>
import { ref, reactive, watch, getCurrentInstance } from 'vue';
import api from '../api';

const { proxy } = getCurrentInstance();
const props = defineProps({
  modelValue: Boolean,
  orderNo: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue', 'done']);

const loading = ref(false);
const paying = ref(false);
const refunding = ref(false);
const settled = ref(false);
const info = reactive({ order_no: '', total_price: '0.00', coupon_price: '0.00', payable: '0.00', paid: '0.00', remaining: '0.00' });
const payForm = reactive({ channel: 'cash', amount: '', tendered: '', auth_code: '', voucher_code: '', voucher_platform: 'douyin' });
const payments = ref([]);
const refundVisible = ref(false);
const refundForm = reactive({ amount: '', reason: '' });

watch(
  () => props.modelValue,
  (v) => {
    if (v && props.orderNo) {
      settled.value = false;
      payments.value = [];
      enterCheckout();
    }
  }
);

function enterCheckout() {
  loading.value = true;
  api.checkout(props.orderNo).then((res) => {
    Object.assign(info, res.data || {});
    payForm.amount = info.remaining;
    if (Number(info.remaining) <= 0) settled.value = true;
  }).finally(() => {
    loading.value = false;
  });
}

function doPay() {
  if (Number(payForm.amount) <= 0) {
    proxy.$message.warning('金额需大于 0');
    return;
  }
  paying.value = true;
  api.pay(props.orderNo, {
    channel: payForm.channel,
    amount: payForm.amount,
    tendered: payForm.channel === 'cash' ? payForm.tendered : '',
    auth_code: payForm.auth_code,
    idem_key: props.orderNo + '-' + Date.now(),
  })
    .then((res) => {
      const d = res.data || {};
      proxy.$message.success(d.status === 'success' ? '收款成功' : '已发起，等待支付结果');
      payments.value.unshift({ payment_no: d.payment_no, channel: payForm.channel, amount: payForm.amount, status: d.status || 'success' });
      if (Number(d.change_amount || 0) > 0) proxy.$message.info('找零 ¥' + d.change_amount);
      enterCheckout();
    })
    .finally(() => {
      paying.value = false;
    });
}

function syncPayment(row) {
  api.paymentResult(row.payment_no).then((res) => {
    Object.assign(row, res.data || {});
    if (row.status === 'success') enterCheckout();
  });
}

function closePayment(row) {
  proxy.$modal.confirm('撤销该分笔收款？').then(() => {
    api.closePayment(row.payment_no).then(() => {
      row.status = 'closed';
      proxy.$message.success('已撤销');
      enterCheckout();
    });
  });
}

function cancelCheckout() {
  api.cancelCheckout(props.orderNo).then(() => {
    proxy.$message.success('已取消结账');
    close();
  });
}

function queryVoucher() {
  if (!payForm.voucher_code || !payForm.voucher_platform) {
    proxy.$message.warning('请选择券平台并输入券码');
    return;
  }
  api.queryVoucher({ platform: payForm.voucher_platform, code: payForm.voucher_code }).then((res) => {
    const d = res.data || {};
    if (d.valid === false) proxy.$message.warning('券码无效');
    else proxy.$message.success(`券有效：${d.title || ''} 面额 ¥${d.face_value || '0.00'}`);
  });
}

function redeemVoucher() {
  if (!payForm.voucher_code || !payForm.voucher_platform) {
    proxy.$message.warning('请选择券平台并输入券码');
    return;
  }
  api.redeemVoucher({ platform: payForm.voucher_platform, code: payForm.voucher_code, order_no: props.orderNo }).then(() => {
    proxy.$message.success('核销成功');
    enterCheckout();
  });
}

function doRefund() {
  if (Number(refundForm.amount) <= 0) {
    proxy.$message.warning('退款金额需大于 0');
    return;
  }
  refunding.value = true;
  api.refund(props.orderNo, { amount: refundForm.amount, reason: refundForm.reason })
    .then((res) => {
      const d = res.data || {};
      proxy.$message.success('退款已提交' + (d.status === 'pending' ? '（渠道处理中转人工跟进）' : ''));
      refundVisible.value = false;
      enterCheckout();
    })
    .finally(() => {
      refunding.value = false;
    });
}

function close() {
  emit('update:modelValue', false);
  if (settled.value) emit('done');
}
</script>

<style scoped>
.mb12 {
  margin-bottom: 12px;
}
.mt12 {
  margin-top: 12px;
}
.payable {
  color: #f56c6c;
  font-weight: 700;
}
.remain {
  color: #e6a23c;
  font-weight: 700;
}
.ml8 {
  margin-left: 8px;
}
</style>
