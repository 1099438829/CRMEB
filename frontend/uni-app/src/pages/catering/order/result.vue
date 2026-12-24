<template>
  <view class="order-result">
    <view v-if="order.order_no" class="result-card">
      <view class="status-icon">{{ statusIcon }}</view>
      <view class="status-text">{{ statusText }}</view>
      <view v-if="order.pickup_no" class="pickup-no">
        <text class="label">{{ $t('取餐号') }}</text>
        <text class="no">{{ order.pickup_no }}</text>
      </view>
      <view class="row"><text class="label">{{ $t('订单号') }}</text><text>{{ order.order_no }}</text></view>
      <view class="row" v-if="order.table_no"><text class="label">{{ $t('桌台') }}</text><text>{{ order.table_no }}</text></view>
      <view class="row"><text class="label">{{ $t('金额') }}</text><text>¥{{ order.pay_price || order.total_price || '0.00' }}</text></view>
      <view class="row"><text class="label">{{ $t('已付') }}</text><text>¥{{ order.paid_amount || '0.00' }}</text></view>

      <view class="items" v-if="items.length">
        <view v-for="(it, i) in items" :key="i" class="item-row">
          <text>{{ it.product_name || it.store_name || ('菜品#' + it.product_id) }}</text>
          <text>x{{ it.cart_num || it.num }}</text>
        </view>
      </view>

      <view class="btn-row">
        <button v-if="canCancel" class="btn ghost" @click="cancelOrder">{{ $t('取消订单') }}</button>
        <button class="btn" type="primary" @click="refresh">{{ $t('刷新状态') }}</button>
      </view>
    </view>
    <view v-else class="loading">{{ $t('订单加载中…') }}</view>
  </view>
</template>

<script>
import i18n from '@/utils/lang.js';
import { cateringOrderDetailApi, cateringCancelOrderApi } from '@/api/catering.js';

const STATUS_TEXT = {
  held: '已下单，待商家确认',
  pending_payment: '待支付',
  processing: '商家制作中',
  ready: '已出餐',
  completed: '已完成',
  canceled: '已取消',
};

export default {
  data() {
    return {
      orderNo: '',
      order: {},
      timer: null,
    };
  },
  computed: {
    items() {
      return this.order.items || this.order.order_items || [];
    },
    statusText() {
      return i18n.t(STATUS_TEXT[this.order.status] || '处理中');
    },
    statusIcon() {
      return { canceled: '✕', completed: '✓', ready: '✓' }[this.order.status] || '…';
    },
    canCancel() {
      return ['held', 'pending_payment'].includes(this.order.status) && Number(this.order.paid_amount || 0) === 0;
    },
  },
  onLoad(options) {
    this.orderNo = (options && options.order_no) || '';
    this.refresh();
    // 轻量轮询订单状态
    this.timer = setInterval(() => this.refresh(true), 15000);
  },
  onUnload() {
    if (this.timer) clearInterval(this.timer);
  },
  methods: {
    refresh(silent) {
      if (!this.orderNo) return;
      cateringOrderDetailApi(this.orderNo)
        .then((res) => {
          this.order = res.data || {};
        })
        .catch(() => {
          if (!silent) uni.showToast({ title: i18n.t('订单不存在'), icon: 'none' });
        });
    },
    cancelOrder() {
      uni.showModal({
        title: '取消订单',
        content: i18n.t('确认取消该订单？'),
        success: (r) => {
          if (!r.confirm) return;
          cateringCancelOrderApi(this.orderNo).then(() => {
            uni.showToast({ title: i18n.t('已取消') });
            this.refresh();
          });
        },
      });
    },
  },
};
</script>

<style lang="scss" scoped>
.order-result {
  min-height: 100vh;
  background: #f5f6f7;
  padding: 30rpx;
}
.result-card {
  background: #fff;
  border-radius: 16rpx;
  padding: 40rpx 30rpx;
}
.status-icon {
  width: 100rpx;
  height: 100rpx;
  line-height: 100rpx;
  border-radius: 50%;
  background: #ecf5ff;
  color: #409eff;
  text-align: center;
  font-size: 48rpx;
  margin: 0 auto 16rpx;
}
.status-text {
  text-align: center;
  font-size: 34rpx;
  font-weight: 600;
  margin-bottom: 24rpx;
}
.pickup-no {
  text-align: center;
  margin-bottom: 24rpx;
  .label {
    display: block;
    color: #909399;
    font-size: 24rpx;
  }
  .no {
    font-size: 72rpx;
    font-weight: 700;
    color: #409eff;
  }
}
.row {
  display: flex;
  justify-content: space-between;
  padding: 12rpx 0;
  font-size: 27rpx;
  border-bottom: 1rpx solid #f2f3f5;
  .label {
    color: #909399;
  }
}
.items {
  margin: 20rpx 0;
  .item-row {
    display: flex;
    justify-content: space-between;
    font-size: 26rpx;
    padding: 8rpx 0;
    color: #606266;
  }
}
.btn-row {
  display: flex;
  margin-top: 30rpx;
  .btn {
    flex: 1;
    margin: 0 10rpx;
    border-radius: 44rpx;
    &.ghost {
      background: #fff;
      color: #f56c6c;
      border: 1rpx solid #fbc4c4;
    }
  }
}
.loading {
  padding: 200rpx 0;
  text-align: center;
  color: #909399;
}
</style>
