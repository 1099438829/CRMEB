<template>
  <view class="staff-board">
    <!-- 今日营收卡片 -->
    <view class="stat-cards">
      <view class="stat-card">
        <view class="num">¥{{ today.total_amount || '0.00' }}</view>
        <view class="label">{{ $t('今日营收') }}</view>
      </view>
      <view class="stat-card" @click="goOrders('held')">
        <view class="num warn">{{ today.pending_delivery || 0 }}</view>
        <view class="label">{{ $t('待接单') }}</view>
      </view>
      <view class="stat-card">
        <view class="num">{{ today.order_count || 0 }}</view>
        <view class="label">{{ $t('订单数') }}</view>
      </view>
    </view>

    <!-- 桌台状态 -->
    <view class="section-title">
      <text>{{ $t('桌台状态') }}</text>
      <text class="link" @click="loadAll">{{ $t('刷新') }}</text>
    </view>
    <view class="table-grid">
      <view v-for="t in tables" :key="t.id" class="table-cell" :class="t.status || 'free'">
        <view class="t-name">{{ t.name }}</view>
        <view class="t-status">{{ statusText(t.status) }}</view>
      </view>
      <view v-if="!tables.length" class="empty">{{ $t('暂无桌台') }}</view>
    </view>

    <view class="section-title"><text>{{ $t('快捷入口') }}</text></view>
    <view class="entry-grid">
      <view class="entry" @click="goOrders('')"><view class="e-icon">📋</view><view>{{ $t('订单管理') }}</view></view>
      <view class="entry" @click="soldoutVisible = true"><view class="e-icon">🚫</view><view>{{ $t('快速估清') }}</view></view>
    </view>

    <!-- 快速估清 -->
    <view v-if="soldoutVisible" class="mask" @click="soldoutVisible = false">
      <view class="panel" @click.stop>
        <view class="panel-title">{{ $t('快速估清') }}</view>
        <input v-model="soldoutProductId" type="number" class="panel-input" :placeholder="$t('菜品ID')" />
        <input v-model="soldoutRemain" type="number" class="panel-input" :placeholder="$t('剩余数量（0=售罄，-1=恢复）')" />
        <view class="panel-btns">
          <button class="p-btn ghost" @click="soldoutVisible = false">{{ $t('取消') }}</button>
          <button class="p-btn" type="primary" @click="submitSoldout">{{ $t('确定') }}</button>
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import i18n from '@/utils/lang.js';
import { cateringStaffTodayApi, cateringStaffTablesApi, cateringStaffSoldoutApi } from '@/api/catering.js';

export default {
  data() {
    return {
      today: {},
      tables: [],
      soldoutVisible: false,
      soldoutProductId: '',
      soldoutRemain: '0',
    };
  },
  onShow() {
    this.loadAll();
  },
  methods: {
    statusText(s) {
      return i18n.t({ free: '空闲', occupied: '就餐中', dirty: '待清台' }[s] || '空闲');
    },
    loadAll() {
      cateringStaffTodayApi().then((res) => {
        this.today = res.data || {};
      }).catch(() => {});
      cateringStaffTablesApi().then((res) => {
        this.tables = res.data || [];
      }).catch(() => {});
    },
    goOrders(status) {
      uni.navigateTo({ url: `/pages/catering/staff/orders?status=${status}` });
    },
    submitSoldout() {
      const pid = Number(this.soldoutProductId);
      if (!pid) {
        uni.showToast({ title: i18n.t('请输入菜品ID'), icon: 'none' });
        return;
      }
      cateringStaffSoldoutApi({ product_id: pid, remain_num: Number(this.soldoutRemain) }).then(() => {
        uni.showToast({ title: i18n.t('已生效') });
        this.soldoutVisible = false;
      });
    },
  },
};
</script>

<style lang="scss" scoped>
.staff-board {
  min-height: 100vh;
  background: #f5f6f7;
  padding: 24rpx;
}
.stat-cards {
  display: flex;
  .stat-card {
    flex: 1;
    background: #fff;
    border-radius: 16rpx;
    padding: 28rpx 0;
    margin: 0 8rpx;
    text-align: center;
    .num {
      font-size: 34rpx;
      font-weight: 700;
      &.warn {
        color: #e6a23c;
      }
    }
    .label {
      color: #909399;
      font-size: 24rpx;
      margin-top: 6rpx;
    }
  }
}
.section-title {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin: 30rpx 8rpx 16rpx;
  font-size: 30rpx;
  font-weight: 600;
  .link {
    color: #409eff;
    font-size: 26rpx;
    font-weight: 400;
  }
}
.table-grid {
  display: flex;
  flex-wrap: wrap;
  background: #fff;
  border-radius: 16rpx;
  padding: 16rpx;
  .table-cell {
    width: 158rpx;
    margin: 10rpx;
    border-radius: 12rpx;
    padding: 20rpx 0;
    text-align: center;
    background: #f0f9eb;
    &.occupied {
      background: #fef0f0;
    }
    &.dirty {
      background: #fdf6ec;
    }
    .t-name {
      font-size: 28rpx;
      font-weight: 600;
    }
    .t-status {
      font-size: 22rpx;
      color: #909399;
      margin-top: 4rpx;
    }
  }
  .empty {
    width: 100%;
    text-align: center;
    color: #909399;
    padding: 40rpx 0;
    font-size: 26rpx;
  }
}
.entry-grid {
  display: flex;
  background: #fff;
  border-radius: 16rpx;
  padding: 24rpx 0;
  .entry {
    flex: 1;
    text-align: center;
    font-size: 26rpx;
    .e-icon {
      font-size: 44rpx;
      margin-bottom: 8rpx;
    }
  }
}
.mask {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  .panel {
    width: 560rpx;
    background: #fff;
    border-radius: 16rpx;
    padding: 32rpx;
    .panel-title {
      font-size: 32rpx;
      font-weight: 600;
      text-align: center;
      margin-bottom: 24rpx;
    }
    .panel-input {
      background: #f5f6f7;
      border-radius: 10rpx;
      padding: 18rpx 20rpx;
      margin-bottom: 20rpx;
      font-size: 27rpx;
    }
    .panel-btns {
      display: flex;
      .p-btn {
        flex: 1;
        margin: 0 8rpx;
        border-radius: 40rpx;
        &.ghost {
          background: #f5f6f7;
          color: #606266;
        }
      }
    }
  }
}
</style>
