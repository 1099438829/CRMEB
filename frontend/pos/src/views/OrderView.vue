<template>
  <div class="order-view">
    <div class="left">
      <div class="menu-cates">
        <div
          v-for="(cate, ci) in categories"
          :key="ci"
          class="cate"
          :class="{ on: activeCate === ci }"
          @click="activeCate = ci"
        >{{ cate.name || (t('categoryWord') + ' ' + (ci + 1)) }}</div>
      </div>
      <div class="menu-dishes">
        <div v-for="dish in currentDishes" :key="dish.product_id" class="dish" @click="addDish(dish)">
          <div class="d-name">{{ dish.store_name || dish.product_name }}</div>
          <div class="d-price">¥{{ dish.price }}</div>
          <el-tag v-if="dish.soldout" size="small" type="warning">{{ t('soldoutTag') }}</el-tag>
        </div>
        <div v-if="!currentDishes.length" class="empty">{{ t('noDishes') }}</div>
      </div>
    </div>

    <div class="right">
      <div class="order-head">
        <div>
          <div class="o-title">{{ order.table_no || t('currentOrder') }}</div>
          <div class="o-no">{{ order.order_no || t('notOpened') }}</div>
        </div>
        <el-button size="small" @click="$emit('back')">{{ t('backTables') }}</el-button>
      </div>

      <div class="cart-list">
        <div v-for="(it, i) in cartItems" :key="i" class="cart-item">
          <div class="c-name">{{ it.name }}</div>
          <div class="c-ops">
            <el-button size="small" circle @click="dec(it)">-</el-button>
            <span class="c-num">{{ it.num }}</span>
            <el-button size="small" circle type="primary" @click="inc(it)">+</el-button>
          </div>
          <div class="c-price">¥{{ (it.num * Number(it.price)).toFixed(2) }}</div>
          <el-button size="small" text type="danger" @click="voidFromCart(it)">{{ t('voidShort') }}</el-button>
        </div>
        <div v-if="!cartItems.length" class="empty">{{ t('emptyCartHint') }}</div>
      </div>

      <div class="cart-total">
        {{ t('totalLabel') }}<span class="total-num">¥{{ cartTotal }}</span>
      </div>

      <div class="order-btns">
        <el-button type="primary" :disabled="!cartItems.length" :loading="submitting" @click="submitRound">
          {{ order.order_no && order.order_no !== 'undefined' ? t('placeOrAdd') : t('createOrder') }}
        </el-button>
        <el-button v-if="order.order_no" @click="holdCurrent">{{ t('hold') }}</el-button>
        <el-button v-if="order.order_no" type="success" @click="toCheckout">{{ t('checkout') }}</el-button>
        <el-button v-if="order.order_no && order.status === 'held'" type="warning" @click="acceptCurrent">{{ t('accept') }}</el-button>
        <el-button v-if="order.order_no && order.status === 'processing'" type="warning" @click="readyCurrent">{{ t('serve') }}</el-button>
        <el-button v-if="order.order_no" text @click="reprint">{{ t('reprint') }}</el-button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, getCurrentInstance } from 'vue';
import { ElMessageBox } from 'element-plus';
import api from '../api';
import { t } from '../i18n';

const { proxy } = getCurrentInstance();
const props = defineProps({
  order: { type: Object, default: () => ({}) },
  menu: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['back', 'open-checkout']);

const activeCate = ref(0);
const cartItems = ref([]);
const submitting = ref(false);

const categories = computed(() => props.menu.categories || props.menu.cates || []);
const dishes = computed(() => props.menu.dishes || props.menu.list || []);
const currentDishes = computed(() => {
  const cate = categories.value[activeCate.value];
  if (!cate) return dishes.value;
  const cid = cate.id !== undefined ? cate.id : cate.cate_id;
  const filtered = dishes.value.filter((d) => String(d.cate_id) === String(cid));
  return filtered.length ? filtered : dishes.value;
});
const cartTotal = computed(() =>
  cartItems.value.reduce((s, i) => s + i.num * Number(i.price), 0).toFixed(2)
);

function addDish(dish) {
  if (dish.soldout) {
    proxy.$message.warning(t('dishSoldout'));
    return;
  }
  const exist = cartItems.value.find((i) => i.product_id === dish.product_id);
  if (exist) exist.num += 1;
  else cartItems.value.push({ product_id: dish.product_id, sku_unique: dish.sku_unique || '', name: dish.store_name || dish.product_name, price: dish.price, num: 1 });
}

function inc(it) {
  it.num += 1;
}

function dec(it) {
  it.num -= 1;
  if (it.num <= 0) cartItems.value = cartItems.value.filter((x) => x !== it);
}

function voidFromCart(it) {
  cartItems.value = cartItems.value.filter((x) => x !== it);
}

function ensureOrder() {
  if (props.order.order_no && props.order.order_no !== 'undefined') return Promise.resolve(props.order.order_no);
  return api
    .createOrder({ order_type: props.order.table_no === '自提' ? 'takeaway' : 'dine_in', table_no: props.order.table_no || '', session_id: props.order.session_id || 0, items: [] })
    .then((res) => {
      const no = res.data && res.data.order_no;
      props.order.order_no = no;
      return no;
    });
}

function submitRound() {
  if (!cartItems.value.length) return;
  submitting.value = true;
  const items = cartItems.value.map((i) => ({ product_id: i.product_id, sku_unique: i.sku_unique, num: i.num }));
  ensureOrder()
    .then((orderNo) => api.addRound(orderNo, items))
    .then(() => {
      proxy.$message.success(t('orderPlaced'));
      cartItems.value = [];
    })
    .finally(() => {
      submitting.value = false;
    });
}

function holdCurrent() {
  api.holdOrder(props.order.order_no).then(() => {
    proxy.$message.success(t('heldOk'));
    emit('back');
  });
}

function acceptCurrent() {
  api.acceptOrder(props.order.order_no).then(() => {
    proxy.$message.success(t('acceptedOk'));
    props.order.status = 'processing';
  });
}

function readyCurrent() {
  api.readyOrder(props.order.order_no).then(() => {
    proxy.$message.success(t('servedOk'));
    props.order.status = 'ready';
  });
}

function reprint() {
  api.reprint(props.order.order_no).then(() => proxy.$message.success(t('reprintQueued')));
}

function toCheckout() {
  if (!props.order.order_no) return;
  emit('open-checkout', props.order.order_no);
}
</script>

<style scoped>
.order-view {
  display: flex;
  height: calc(100vh - 92px);
  gap: 12px;
}
.left {
  flex: 1;
  display: flex;
  background: #fff;
  border-radius: 8px;
  overflow: hidden;
}
.menu-cates {
  width: 110px;
  background: #f7f8fa;
  overflow-y: auto;
}
.cate {
  padding: 16px 8px;
  text-align: center;
  cursor: pointer;
  font-size: 14px;
}
.cate.on {
  background: #fff;
  color: #409eff;
  font-weight: 600;
}
.menu-dishes {
  flex: 1;
  display: flex;
  flex-wrap: wrap;
  align-content: flex-start;
  gap: 10px;
  padding: 12px;
  overflow-y: auto;
}
.dish {
  width: 118px;
  border: 1px solid #ebeef5;
  border-radius: 8px;
  padding: 12px 8px;
  text-align: center;
  cursor: pointer;
}
.dish:hover {
  border-color: #409eff;
}
.d-name {
  font-size: 13px;
  height: 36px;
  overflow: hidden;
}
.d-price {
  color: #f56c6c;
  margin-top: 6px;
}
.right {
  width: 380px;
  background: #fff;
  border-radius: 8px;
  display: flex;
  flex-direction: column;
  padding: 12px;
}
.order-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-bottom: 1px solid #ebeef5;
  padding-bottom: 8px;
}
.o-title {
  font-weight: 600;
}
.o-no {
  color: #909399;
  font-size: 12px;
}
.cart-list {
  flex: 1;
  overflow-y: auto;
  margin: 8px 0;
}
.cart-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px 0;
  border-bottom: 1px dashed #ebeef5;
}
.c-name {
  flex: 1;
  font-size: 13px;
}
.c-ops {
  display: flex;
  align-items: center;
  gap: 6px;
}
.c-num {
  min-width: 20px;
  text-align: center;
}
.c-price {
  width: 70px;
  text-align: right;
  color: #f56c6c;
}
.cart-total {
  text-align: right;
  padding: 8px 0;
  font-size: 14px;
}
.total-num {
  color: #f56c6c;
  font-size: 20px;
  font-weight: 700;
}
.order-btns {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.empty {
  width: 100%;
  text-align: center;
  color: #909399;
  padding: 40px 0;
}
</style>
