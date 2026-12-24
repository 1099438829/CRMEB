<template>
  <LoginView v-if="!ready" @ready="onReady" />
  <el-container v-else class="pos-layout">
    <el-header class="pos-header">
      <div class="brand">餐饮 POS 收银台</div>
      <div class="shift-info">
        <el-tag v-if="shift && shift.id" type="success" size="small">班次 {{ shift.shift_no || shift.id }}</el-tag>
        <el-tag v-else type="warning" size="small">未开班</el-tag>
      </div>
      <div class="header-right">
        <span class="store-name">{{ terminal.store_name || ('门店#' + terminal.store_id) }}</span>
        <el-button size="small" @click="refreshShift">刷新班次</el-button>
        <el-button size="small" type="danger" plain @click="unbind">解绑终端</el-button>
      </div>
    </el-header>
    <el-container>
      <el-aside width="120px" class="pos-nav">
        <div
          v-for="nav in navs"
          :key="nav.key"
          class="nav-item"
          :class="{ active: view === nav.key }"
          @click="view = nav.key"
        >
          <div class="nav-icon">{{ nav.icon }}</div>
          <div class="nav-label">{{ nav.label }}</div>
          <el-badge v-if="nav.key === 'delivery' && pendingDelivery > 0" :value="pendingDelivery" class="nav-badge" />
        </div>
      </el-aside>
      <el-main class="pos-main">
        <TablesView v-if="view === 'tables'" @open-order="openOrder" />
        <OrderView v-else-if="view === 'order'" :order="currentOrder" :menu="menuData" @back="view = 'tables'" @open-checkout="openCheckout" />
        <DeliveryView v-else-if="view === 'delivery'" @changed="loadBadge" />
        <PrintView v-else-if="view === 'print'" />
        <ShiftView v-else-if="view === 'shift'" @changed="refreshShift" />
      </el-main>
    </el-container>
    <CheckoutDialog v-model="checkoutVisible" :order-no="checkoutOrderNo" @done="onCheckoutDone" />
  </el-container>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { ElMessageBox } from 'element-plus';
import api, { getTerminal, setTerminal } from './api';
import LoginView from './views/LoginView.vue';
import TablesView from './views/TablesView.vue';
import OrderView from './views/OrderView.vue';
import CheckoutDialog from './views/CheckoutDialog.vue';
import DeliveryView from './views/DeliveryView.vue';
import PrintView from './views/PrintView.vue';
import ShiftView from './views/ShiftView.vue';

const navs = [
  { key: 'tables', label: '桌台', icon: '🍽' },
  { key: 'order', label: '点单', icon: '📝' },
  { key: 'delivery', label: '外卖', icon: '🛵' },
  { key: 'print', label: '打印', icon: '🖨' },
  { key: 'shift', label: '交班', icon: '💰' },
];

const ready = ref(false);
const terminal = ref(getTerminal());
const view = ref('tables');
const shift = ref(null);
const menuData = ref({});
const currentOrder = ref(null);
const checkoutVisible = ref(false);
const checkoutOrderNo = ref('');
const pendingDelivery = ref(0);

function onReady() {
  terminal.value = getTerminal();
  ready.value = true;
  init();
}

function init() {
  refreshShift();
  loadMenu();
  loadBadge();
}

function refreshShift() {
  api.currentShift().then((res) => {
    shift.value = res.data || null;
  }).catch(() => {
    shift.value = null;
  });
}

function loadMenu() {
  api.menu().then((res) => {
    menuData.value = res.data || {};
  }).catch(() => {});
}

function loadBadge() {
  api.orders({ status: 'held', source: '' }).then((res) => {
    const d = res.data || {};
    const list = d.list || d.data || [];
    pendingDelivery.value = list.filter((o) => o.source === 'platform' || o.order_type === 'delivery').length;
  }).catch(() => {});
}

function openOrder(order) {
  currentOrder.value = order;
  view.value = 'order';
}

function openCheckout(orderNo) {
  checkoutOrderNo.value = orderNo;
  checkoutVisible.value = true;
}

function onCheckoutDone() {
  checkoutVisible.value = false;
  view.value = 'tables';
}

function unbind() {
  ElMessageBox.confirm('解绑后需重新录入终端信息，确认？', '解绑终端', { type: 'warning' }).then(() => {
    setTerminal({});
    ready.value = false;
  });
}

onMounted(() => {
  const t = getTerminal();
  ready.value = !!(t && t.token && t.store_id);
  if (ready.value) init();
  setInterval(loadBadge, 30000);
});
</script>

<style>
html,
body,
#app {
  height: 100%;
  margin: 0;
}
.pos-layout {
  height: 100vh;
}
.pos-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: #1f2d3d;
  color: #fff;
}
.pos-header .brand {
  font-size: 18px;
  font-weight: 600;
}
.header-right {
  display: flex;
  align-items: center;
  gap: 10px;
}
.store-name {
  font-size: 13px;
  opacity: 0.85;
}
.pos-nav {
  background: #001529;
  color: #fff;
}
.nav-item {
  position: relative;
  padding: 18px 0;
  text-align: center;
  cursor: pointer;
  opacity: 0.75;
}
.nav-item.active {
  opacity: 1;
  background: #1890ff;
}
.nav-icon {
  font-size: 22px;
}
.nav-label {
  font-size: 12px;
  margin-top: 4px;
}
.nav-badge {
  position: absolute;
  top: 6px;
  right: 18px;
}
.pos-main {
  background: #f0f2f5;
  padding: 12px;
}
</style>
