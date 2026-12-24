<template>
  <el-dialog :model-value="modelValue" :title="t('checkoutTitle')" width="640px" @close="close" destroy-on-close>
    <div v-loading="loading">
      <el-descriptions :column="2" border size="small" class="mb12">
        <el-descriptions-item :label="t('orderNoLabel')">{{ info.order_no }}</el-descriptions-item>
        <el-descriptions-item :label="t('orderTotal')">¥{{ info.total_price }}</el-descriptions-item>
        <el-descriptions-item :label="t('discount')">¥{{ info.coupon_price }}</el-descriptions-item>
        <el-descriptions-item :label="t('payable')">
          <span class="payable">¥{{ info.payable }}</span>
        </el-descriptions-item>
        <el-descriptions-item :label="t('paidLabel')">¥{{ info.paid }}</el-descriptions-item>
        <el-descriptions-item :label="t('remainingLabel')">
          <span class="remain">¥{{ info.remaining }}</span>
        </el-descriptions-item>
      </el-descriptions>

      <!-- 收款 -->
      <el-form inline>
        <el-form-item :label="t('payMethod')">
          <el-radio-group v-model="payForm.channel">
            <el-radio-button value="cash">{{ t('cash') }}</el-radio-button>
            <el-radio-button value="scan">{{ t('qrPay') }}</el-radio-button>
            <el-radio-button value="voucher">{{ t('voucher') }}</el-radio-button>
          </el-radio-group>
        </el-form-item>
        <el-form-item :label="t('amountLabel')">
          <el-input v-model="payForm.amount" style="width: 120px" />
        </el-form-item>
      </el-form>
      <el-form inline v-if="payForm.channel === 'cash'">
        <el-form-item :label="t('cashTendered')">
          <el-input v-model="payForm.tendered" style="width: 120px" :placeholder="t('sameAsAmount')" />
        </el-form-item>
      </el-form>
      <el-form inline v-if="payForm.channel === 'scan'">
        <el-form-item :label="t('authCodeLabel')">
          <el-input v-model="payForm.auth_code" style="width: 260px" :placeholder="t('authCodeHint')" />
        </el-form-item>
      </el-form>
      <el-form inline v-if="payForm.channel === 'voucher'">
        <el-form-item :label="t('voucherPlatform')">
          <el-select v-model="payForm.voucher_platform" style="width: 140px" :placeholder="t('required')">
            <el-option :label="t('douyin')" value="douyin" />
            <el-option :label="t('taobao')" value="taobao" />
            <el-option :label="t('dianping')" value="dianping" />
          </el-select>
        </el-form-item>
        <el-form-item :label="t('voucherCodeLabel')">
          <el-input v-model="payForm.voucher_code" style="width: 200px" :placeholder="t('voucherCodeHint')" />
          <el-button class="ml8" @click="queryVoucher">{{ t('checkVoucher') }}</el-button>
          <el-button type="primary" @click="redeemVoucher">{{ t('redeemDeduct') }}</el-button>
        </el-form-item>
      </el-form>

      <div class="mb12">
        <el-button type="primary" :loading="paying" :disabled="settled" @click="doPay">{{ t('collect') }}</el-button>
        <el-button :disabled="settled" @click="cancelCheckout">{{ t('cancelCheckout') }}</el-button>
        <el-button type="danger" plain @click="refundVisible = true">{{ t('refund') }}</el-button>
      </div>

      <!-- 分笔记录 -->
      <el-table :data="payments" size="small" v-if="payments.length">
        <el-table-column :label="t('paymentNo')" prop="payment_no" min-width="140" />
        <el-table-column :label="t('channelCol')" width="110">
          <template #default="{ row }">{{ channelText(row.channel) }}</template>
        </el-table-column>
        <el-table-column :label="t('amountCol')" prop="amount" width="90" />
        <el-table-column :label="t('statusCol')" width="110">
          <template #default="{ row }">
            <el-tag size="small" :type="row.status === 'success' ? 'success' : (row.status === 'failed' ? 'danger' : 'warning')">
              {{ payStatusText(row.status) }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column :label="t('actionsCol')" width="120">
          <template #default="{ row }">
            <el-button v-if="row.status === 'paying' || row.status === 'unknown'" size="small" text @click="syncPayment(row)">{{ t('queryBtn') }}</el-button>
            <el-button v-if="row.status === 'paying'" size="small" text type="danger" @click="closePayment(row)">{{ t('voidBtn') }}</el-button>
          </template>
        </el-table-column>
      </el-table>

      <el-alert v-if="settled" type="success" :title="t('paidFull')" :closable="false" class="mt12" />
    </div>

    <el-dialog v-model="refundVisible" :title="t('refundTitle')" width="420px" append-to-body destroy-on-close>
      <el-form label-width="90px">
        <el-form-item :label="t('refundAmount')"><el-input v-model="refundForm.amount" /></el-form-item>
        <el-form-item :label="t('reasonLabel')"><el-input v-model="refundForm.reason" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="refundVisible = false">{{ t('cancelBtn') }}</el-button>
        <el-button type="danger" :loading="refunding" @click="doRefund">{{ t('confirmRefund') }}</el-button>
      </template>
    </el-dialog>
  </el-dialog>
</template>

<script setup>
import { ref, reactive, watch, getCurrentInstance } from 'vue';
import api from '../api';
import { t } from '../i18n';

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

function channelText(c) {
  return { cash: t('cash'), scan: t('qrPay'), voucher: t('voucher'), yue: t('balancePay') }[c] || c;
}

function payStatusText(st) {
  return { success: t('paySuccess'), paying: t('payingState'), failed: t('payFailed'), unknown: t('payUnknown'), closed: t('payClosed') }[st] || st;
}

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
    proxy.$message.warning(t('amountPositive'));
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
      proxy.$message.success(d.status === 'success' ? t('collectOk') : t('initiated'));
      payments.value.unshift({ payment_no: d.payment_no, channel: payForm.channel, amount: payForm.amount, status: d.status || 'success' });
      if (Number(d.change_amount || 0) > 0) proxy.$message.info(t('changeMsg', { n: d.change_amount }));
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
  proxy.$modal.confirm(t('voidConfirm')).then(() => {
    api.closePayment(row.payment_no).then(() => {
      row.status = 'closed';
      proxy.$message.success(t('voided'));
      enterCheckout();
    });
  });
}

function cancelCheckout() {
  api.cancelCheckout(props.orderNo).then(() => {
    proxy.$message.success(t('checkoutCanceled'));
    close();
  });
}

function queryVoucher() {
  if (!payForm.voucher_code || !payForm.voucher_platform) {
    proxy.$message.warning(t('pickPlatformCode'));
    return;
  }
  api.queryVoucher({ platform: payForm.voucher_platform, code: payForm.voucher_code }).then((res) => {
    const d = res.data || {};
    if (d.valid === false) proxy.$message.warning(t('voucherInvalid'));
    else proxy.$message.success(t('voucherValid', { title: d.title || '', v: d.face_value || '0.00' }));
  });
}

function redeemVoucher() {
  if (!payForm.voucher_code || !payForm.voucher_platform) {
    proxy.$message.warning(t('pickPlatformCode'));
    return;
  }
  api.redeemVoucher({ platform: payForm.voucher_platform, code: payForm.voucher_code, order_no: props.orderNo }).then(() => {
    proxy.$message.success(t('redeemOk'));
    enterCheckout();
  });
}

function doRefund() {
  if (Number(refundForm.amount) <= 0) {
    proxy.$message.warning(t('refundPositive'));
    return;
  }
  refunding.value = true;
  api.refund(props.orderNo, { amount: refundForm.amount, reason: refundForm.reason })
    .then((res) => {
      const d = res.data || {};
      proxy.$message.success(t('refundSubmitted') + (d.status === 'pending' ? t('refundPending') : ''));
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
