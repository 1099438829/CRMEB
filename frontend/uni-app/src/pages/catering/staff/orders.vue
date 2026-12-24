<template>
  <view class="staff-orders">
    <!-- 状态筛选 -->
    <view class="status-tabs">
      <view
        v-for="tab in tabs"
        :key="tab.value"
        class="tab"
        :class="{ on: status === tab.value }"
        @click="switchTab(tab.value)"
      >{{ $t(tab.label) }}</view>
    </view>

    <scroll-view scroll-y class="order-list">
      <view v-for="o in orders" :key="o.order_no" class="order-card">
        <view class="o-head">
          <text class="o-no">{{ o.order_no }}</text>
          <text class="o-status">{{ statusText(o.status) }}</text>
        </view>
        <view class="o-line">
          <text>{{ o.table_no || orderTypeText(o.order_type) }}</text>
          <text class="o-amount">¥{{ o.pay_price || o.total_price || '0.00' }}</text>
        </view>
        <view class="o-items" v-if="o.items && o.items.length">
          <text v-for="(it, i) in o.items" :key="i" class="o-item">
            {{ it.product_name || ('菜品#' + it.product_id) }} x{{ it.cart_num || it.num }}
          </text>
        </view>
        <view class="o-btns">
          <button v-if="o.status === 'held'" class="mini-btn" size="mini" type="primary" @click="accept(o)">{{ $t('接单') }}</button>
          <button v-if="o.status === 'held'" class="mini-btn" size="mini" @click="reject(o)">{{ $t('拒单') }}</button>
          <button v-if="o.status === 'processing'" class="mini-btn" size="mini" type="primary" @click="ready(o)">{{ $t('出餐') }}</button>
          <button v-if="canRefund(o)" class="mini-btn" size="mini" type="warn" @click="refund(o)">{{ $t('退款') }}</button>
        </view>
      </view>
      <view v-if="!orders.length" class="empty">{{ $t('暂无订单') }}</view>
    </scroll-view>
  </view>
</template>

<script>
import i18n from '@/utils/lang.js';
import {
  cateringStaffOrdersApi, cateringStaffAcceptApi, cateringStaffRejectApi,
  cateringStaffReadyApi, cateringStaffRefundApi,
} from '@/api/catering.js';

export default {
  data() {
    return {
      status: '',
      tabs: [
        { label: '全部', value: '' },
        { label: '待接单', value: 'held' },
        { label: '制作中', value: 'processing' },
        { label: '已出餐', value: 'ready' },
        { label: '已完成', value: 'completed' },
      ],
      orders: [],
      timer: null,
    };
  },
  onLoad(options) {
    this.status = (options && options.status) || '';
  },
  onShow() {
    this.load();
    this.timer = setInterval(() => this.load(true), 20000);
  },
  onHide() {
    if (this.timer) clearInterval(this.timer);
  },
  onUnload() {
    if (this.timer) clearInterval(this.timer);
  },
  methods: {
    statusText(s) {
      return i18n.t({ held: '待接单', pending_payment: '待支付', processing: '制作中', ready: '已出餐', completed: '已完成', canceled: '已取消' }[s] || s);
    },
    orderTypeText(t) {
      return { dine_in: '堂食', takeaway: '自提', delivery: '外卖' }[t] ? i18n.t({ dine_in: '堂食', takeaway: '自提', delivery: '外卖' }[t]) : '';
    },
    canRefund(o) {
      return ['processing', 'ready', 'completed'].includes(o.status) && Number(o.paid_amount || 0) > 0;
    },
    switchTab(v) {
      this.status = v;
      this.load();
    },
    load(silent) {
      cateringStaffOrdersApi({ status: this.status, page: 1 })
        .then((res) => {
          const d = res.data || {};
          this.orders = d.data || d.list || (Array.isArray(d) ? d : []);
        })
        .catch(() => {
          if (!silent) uni.showToast({ title: i18n.t('加载失败'), icon: 'none' });
        });
    },
    accept(o) {
      cateringStaffAcceptApi(o.order_no).then(() => {
        uni.showToast({ title: i18n.t('已接单') });
        this.load();
      });
    },
    reject(o) {
      uni.showModal({
        title: i18n.t('拒单'),
        editable: true,
        placeholderText: i18n.t('请输入拒单原因'),
        success: (r) => {
          if (!r.confirm) return;
          cateringStaffRejectApi(o.order_no, r.content || i18n.t('商家拒单')).then(() => {
            uni.showToast({ title: i18n.t('已拒单') });
            this.load();
          });
        },
      });
    },
    ready(o) {
      cateringStaffReadyApi(o.order_no).then(() => {
        uni.showToast({ title: i18n.t('已出餐') });
        this.load();
      });
    },
    refund(o) {
      uni.showModal({
        title: i18n.t('退款'),
        editable: true,
        placeholderText: i18n.t('退款金额（已付 ¥{n}）', { n: o.paid_amount || 0 }),
        success: (r) => {
          if (!r.confirm) return;
          const amount = (r.content || '').trim();
          if (!amount || Number(amount) <= 0) {
            uni.showToast({ title: i18n.t('金额无效'), icon: 'none' });
            return;
          }
          cateringStaffRefundApi(o.order_no, { amount, reason: i18n.t('商家小程序退款') }).then(() => {
            uni.showToast({ title: i18n.t('退款已提交') });
            this.load();
          });
        },
      });
    },
  },
};
</script>

<style lang="scss" scoped>
.staff-orders {
  min-height: 100vh;
  background: #f5f6f7;
}
.status-tabs {
  display: flex;
  background: #fff;
  .tab {
    flex: 1;
    text-align: center;
    padding: 24rpx 0;
    font-size: 27rpx;
    color: #606266;
    &.on {
      color: #409eff;
      font-weight: 600;
      border-bottom: 4rpx solid #409eff;
    }
  }
}
.order-list {
  height: calc(100vh - 100rpx);
  padding: 20rpx;
}
.order-card {
  background: #fff;
  border-radius: 16rpx;
  padding: 24rpx;
  margin-bottom: 20rpx;
  .o-head {
    display: flex;
    justify-content: space-between;
    .o-no {
      font-size: 26rpx;
      color: #909399;
    }
    .o-status {
      color: #409eff;
      font-size: 26rpx;
    }
  }
  .o-line {
    display: flex;
    justify-content: space-between;
    margin-top: 10rpx;
    font-size: 28rpx;
    .o-amount {
      color: #f56c6c;
      font-weight: 600;
    }
  }
  .o-items {
    margin-top: 10rpx;
    .o-item {
      display: inline-block;
      background: #f5f6f7;
      border-radius: 8rpx;
      padding: 4rpx 12rpx;
      font-size: 24rpx;
      color: #606266;
      margin: 6rpx 8rpx 0 0;
    }
  }
  .o-btns {
    margin-top: 16rpx;
    text-align: right;
    .mini-btn {
      margin-left: 12rpx;
    }
  }
}
.empty {
  text-align: center;
  color: #909399;
  padding: 120rpx 0;
  font-size: 26rpx;
}
</style>
