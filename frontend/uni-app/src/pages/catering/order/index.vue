<template>
  <view class="catering-order">
    <!-- 未扫码：提示扫桌码 -->
    <view v-if="!storeId" class="scan-empty">
      <view class="scan-title">{{ $t('扫码点餐') }}</view>
      <view class="scan-desc">{{ $t('请扫描餐桌上的二维码，或输入桌码') }}</view>
      <input v-model="manualCode" class="scan-input" :placeholder="$t('桌码，如 1-3-0')" />
      <button class="scan-btn" type="primary" @click="doScanCode(manualCode)">{{ $t('确认桌码') }}</button>
      <button class="scan-btn ghost" @click="scanQrcode">{{ $t('扫一扫') }}</button>
    </view>

    <view v-else>
      <!-- 桌台信息 -->
      <view class="table-bar">
        <text class="table-name">{{ tableName || $t('自提点餐') }}</text>
        <text v-if="session && session.id" class="table-people">{{ $t('就餐中') }}</text>
        <text v-if="diyMode" class="table-goto" @click="diyMode = false">{{ $t('开始点餐') }}</text>
      </view>

      <!-- DIY 装修首页（后台配置模板时启用，独立渲染，见 diyRenderer） -->
      <DiyHomeRenderer
        v-if="diyMode"
        :nodes="diyNodes"
        :categories="categories"
        :dishes="dishes"
        :table-name="tableName"
        @order="diyMode = false"
        @add-dish="addToCart"
        @pick-cate="pickCate"
      />

      <!-- 分类 + 菜品 -->
      <view v-if="!diyMode" class="menu-body">
        <scroll-view scroll-y class="cate-nav">
          <view
            v-for="(cate, ci) in categories"
            :key="ci"
            class="cate-item"
            :class="{ on: activeCate === ci }"
            @click="activeCate = ci"
          >{{ cate.name || cate.cate_name || $t('分类') + (ci + 1) }}</view>
        </scroll-view>
        <scroll-view scroll-y class="dish-list">
          <view v-for="dish in currentDishes" :key="dish.product_id" class="dish-item">
            <view class="dish-info">
              <view class="dish-name">
                <text>{{ dish.store_name || dish.product_name }}</text>
                <text v-if="dish.soldout" class="soldout-tag">{{ $t('已估清') }}</text>
              </view>
              <view class="dish-price">¥{{ dish.price }}</view>
            </view>
            <view class="dish-ops">
              <view v-if="cartQty(dish) > 0" class="op-btn minus" @click="removeFromCart(dish)">-</view>
              <view v-if="cartQty(dish) > 0" class="op-num">{{ cartQty(dish) }}</view>
              <view v-if="!dish.soldout" class="op-btn plus" @click="addToCart(dish)">+</view>
            </view>
          </view>
          <view v-if="!currentDishes.length" class="menu-empty">{{ $t('该分类暂无菜品') }}</view>
        </scroll-view>
      </view>

      <!-- 购物车栏 -->
      <view v-if="!diyMode" class="cart-bar">
        <view class="cart-total">
          <text class="cart-num">{{ $t('共{n}件', { n: cartCount }) }}</text>
          <text class="cart-price">¥{{ cartTotal }}</text>
        </view>
        <button class="cart-btn" :disabled="!cartCount || submitting" @click="submitOrder">
          {{ submitting ? $t('下单中…') : $t('提交下单') }}
        </button>
      </view>
    </view>
  </view>
</template>

<script>
import i18n from '@/utils/lang.js';
import { cateringScanApi, cateringMenuApi, cateringCreateOrderApi, cateringDiyHomeApi } from '@/api/catering.js';
import DiyHomeRenderer from './diyRenderer.vue';

export default {
  components: { DiyHomeRenderer },
  data() {
    return {
      manualCode: '',
      storeId: 0,
      tableId: 0,
      sessionId: 0,
      tableName: '',
      session: null,
      categories: [],
      dishes: [],
      activeCate: 0,
      cart: {},
      submitting: false,
      diyNodes: [],
      diyMode: false,
    };
  },
  computed: {
    currentDishes() {
      const cate = this.categories[this.activeCate];
      const list = this.dishes;
      if (!cate) return list;
      const cid = cate.id !== undefined ? cate.id : cate.cate_id;
      const filtered = list.filter((d) => String(d.cate_id) === String(cid));
      return filtered.length ? filtered : list;
    },
    cartCount() {
      return Object.values(this.cart).reduce((s, i) => s + i.num, 0);
    },
    cartTotal() {
      const total = Object.values(this.cart).reduce((s, i) => s + i.num * Number(i.price), 0);
      return total.toFixed(2);
    },
  },
  onLoad(options) {
    if (options && options.code) {
      this.doScanCode(decodeURIComponent(options.code));
    } else if (options && options.store_id) {
      // 自提入口：不带桌码直接进菜单
      this.storeId = Number(options.store_id);
      this.tableName = '自提点餐';
      this.loadMenu();
    }
  },
  methods: {
    scanQrcode() {
      uni.scanCode({
        success: (res) => this.doScanCode(res.result || ''),
        fail: () => uni.showToast({ title: i18n.t('扫码取消'), icon: 'none' }),
      });
    },
    doScanCode(code) {
      if (!code) {
        uni.showToast({ title: i18n.t('请输入桌码'), icon: 'none' });
        return;
      }
      cateringScanApi(code)
        .then((res) => {
          const d = res.data || {};
          if (!d.table) {
            uni.showToast({ title: i18n.t('桌码无效'), icon: 'none' });
            return;
          }
          this.storeId = Number(d.table.store_id);
          this.tableId = Number(d.table.id);
          this.tableName = d.table.name || d.table.table_name || '';
          this.session = d.session || null;
          this.sessionId = d.session ? Number(d.session.id) : 0;
          this.loadMenu();
        })
        .catch(() => {});
    },
    loadMenu() {
      uni.showLoading({ title: i18n.t('加载中') });
      cateringMenuApi(this.storeId)
        .then((res) => {
          const d = res.data || {};
          this.categories = d.categories || d.cates || [];
          this.dishes = d.dishes || d.list || [];
          this.loadDiyHome();
        })
        .finally(() => uni.hideLoading());
    },
    loadDiyHome() {
      // 点餐首页 DIY 装修：联动商城 DIY 配置基础设施，模板与渲染独立；失败静默回退内置界面
      cateringDiyHomeApi(this.storeId)
        .then((res) => {
          const d = res.data || {};
          const nodes = (d.value || []).filter((n) => n && !n.isHide);
          this.diyNodes = nodes;
          this.diyMode = !!(d.is_diy && nodes.length);
        })
        .catch(() => {
          this.diyMode = false;
        });
    },
    pickCate(ci) {
      this.activeCate = ci;
      this.diyMode = false;
    },
    cartQty(dish) {
      const item = this.cart[dish.product_id];
      return item ? item.num : 0;
    },
    addToCart(dish) {
      const key = dish.product_id;
      const item = this.cart[key] || { product_id: key, sku_unique: dish.sku_unique || dish.unique_code || '', price: dish.price, name: dish.store_name || dish.product_name, num: 0 };
      item.num += 1;
      this.cart = { ...this.cart, [key]: item };
    },
    removeFromCart(dish) {
      const key = dish.product_id;
      const item = this.cart[key];
      if (!item) return;
      item.num -= 1;
      const next = { ...this.cart };
      if (item.num <= 0) delete next[key];
      else next[key] = item;
      this.cart = next;
    },
    submitOrder() {
      const items = Object.values(this.cart).map((i) => ({
        product_id: i.product_id,
        sku_unique: i.sku_unique || '',
        num: i.num,
      }));
      if (!items.length) return;
      this.submitting = true;
      const uid = Number(uni.getStorageSync('uid') || 0);
      cateringCreateOrderApi({
        store_id: this.storeId,
        order_type: this.tableId ? 'dine_in' : 'takeaway',
        session_id: this.sessionId,
        uid,
        table_no: this.tableName,
        items,
      })
        .then((res) => {
          const orderNo = res.data && res.data.order_no;
          this.cart = {};
          uni.navigateTo({ url: `/pages/catering/order/result?order_no=${orderNo || ''}` });
        })
        .finally(() => {
          this.submitting = false;
        });
    },
  },
};
</script>

<style lang="scss" scoped>
.catering-order {
  min-height: 100vh;
  background: #f5f6f7;
}
.scan-empty {
  padding: 160rpx 60rpx;
  text-align: center;
}
.scan-title {
  font-size: 40rpx;
  font-weight: 600;
  margin-bottom: 16rpx;
}
.scan-desc {
  color: #909399;
  font-size: 26rpx;
  margin-bottom: 40rpx;
}
.scan-input {
  background: #fff;
  border-radius: 12rpx;
  padding: 20rpx 24rpx;
  margin-bottom: 30rpx;
  font-size: 28rpx;
}
.scan-btn {
  margin-bottom: 20rpx;
  border-radius: 44rpx;
  &.ghost {
    background: #fff;
    color: #409eff;
  }
}
.table-bar {
  display: flex;
  align-items: center;
  padding: 24rpx 30rpx;
  background: #fff;
  .table-name {
    font-size: 32rpx;
    font-weight: 600;
  }
  .table-goto {
    margin-left: auto;
    color: #e93323;
    font-size: 26rpx;
  }
  .table-people {
    margin-left: 16rpx;
    font-size: 24rpx;
    color: #67c23a;
  }
}
.menu-body {
  display: flex;
  height: calc(100vh - 220rpx);
}
.cate-nav {
  width: 180rpx;
  background: #f0f1f3;
  height: 100%;
  .cate-item {
    padding: 28rpx 16rpx;
    font-size: 26rpx;
    text-align: center;
    &.on {
      background: #fff;
      color: #409eff;
      font-weight: 600;
    }
  }
}
.dish-list {
  flex: 1;
  background: #fff;
  height: 100%;
  .dish-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 24rpx;
    border-bottom: 1rpx solid #f2f3f5;
    .dish-name {
      font-size: 28rpx;
    }
    .soldout-tag {
      margin-left: 12rpx;
      font-size: 22rpx;
      color: #e6a23c;
  }
    .dish-price {
      color: #f56c6c;
      font-size: 28rpx;
      margin-top: 8rpx;
    }
  }
  .menu-empty {
    padding: 80rpx 0;
    text-align: center;
    color: #909399;
    font-size: 26rpx;
  }
}
.dish-ops {
  display: flex;
  align-items: center;
  .op-btn {
    width: 52rpx;
    height: 52rpx;
    line-height: 52rpx;
    text-align: center;
    border-radius: 50%;
    color: #fff;
    font-size: 34rpx;
    &.plus {
      background: #409eff;
    }
    &.minus {
      background: #dcdfe6;
      color: #606266;
    }
  }
  .op-num {
    min-width: 56rpx;
    text-align: center;
    font-size: 28rpx;
  }
}
.cart-bar {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));
  background: #fff;
  box-shadow: 0 -4rpx 12rpx rgba(0, 0, 0, 0.05);
  .cart-num {
    color: #909399;
    font-size: 24rpx;
    margin-right: 16rpx;
  }
  .cart-price {
    color: #f56c6c;
    font-size: 34rpx;
    font-weight: 600;
  }
  .cart-btn {
    background: #409eff;
    color: #fff;
    border-radius: 44rpx;
    font-size: 28rpx;
    padding: 0 44rpx;
    &[disabled] {
      background: #a0cfff;
      color: #fff;
    }
  }
}
</style>
