<template>
  <!-- 点餐首页 DIY 独立渲染器：与商城 pageDesign 组件字段兼容，但渲染逻辑独立、数据源自门店菜单 -->
  <view class="diy-home">
    <block v-for="(item, index) in shownNodes" :key="index">
      <!-- 轮播图（字段对齐商城 DIY banner：imgList/imgUrl/bgColor） -->
      <view v-if="item.name === 'banner'" class="diy-banner" :style="item.bgColor ? { background: item.bgColor } : {}">
        <swiper v-if="bannerImgs(item).length" class="banner-swiper" circular autoplay :interval="4000">
          <swiper-item v-for="(img, ii) in bannerImgs(item)" :key="ii">
            <image :src="img.imgUrl" mode="aspectFill" class="banner-img" />
          </swiper-item>
        </swiper>
        <view v-else class="banner-placeholder">{{ item.title || $t('门店横幅') }}</view>
      </view>

      <!-- 桌台信息 -->
      <view v-else-if="item.name === 'tableInfo'" class="diy-card table-info">
        <view class="ti-name">{{ tableName || $t('自提点餐') }}</view>
        <view class="ti-desc">{{ $t('扫码点餐，立享门店会员价') }}</view>
      </view>

      <!-- 公告 -->
      <view v-else-if="item.name === 'notice' && item.content" class="diy-notice">
        <text class="notice-tag">{{ item.title || $t('公告') }}</text>
        <text class="notice-text">{{ item.content }}</text>
      </view>

      <!-- 分类导航 -->
      <view v-else-if="item.name === 'cateNav' && categories.length" class="diy-card">
        <view class="diy-title">{{ item.title || $t('分类导航') }}</view>
        <view class="cate-grid">
          <view
            v-for="(cate, ci) in categories"
            :key="ci"
            class="cate-cell"
            @click="$emit('pick-cate', ci)"
          >{{ cate.name || cate.cate_name || $t('分类') + (ci + 1) }}</view>
        </view>
      </view>

      <!-- 热销菜品 -->
      <view v-else-if="item.name === 'hotDishes' && hotList(item).length" class="diy-card">
        <view class="diy-title">{{ item.title || $t('热销菜品') }}</view>
        <view class="hot-grid" :class="{ list: item.layout === 'list' }">
          <view v-for="dish in hotList(item)" :key="dish.product_id" class="hot-item">
            <view class="hot-info">
              <view class="hot-name">{{ dish.store_name || dish.product_name }}</view>
              <view class="hot-price">¥{{ dish.price }}</view>
            </view>
            <view v-if="!dish.soldout" class="hot-add" @click="$emit('add-dish', dish)">+</view>
            <text v-else class="hot-soldout">{{ $t('已估清') }}</text>
          </view>
        </view>
      </view>

      <!-- 点餐入口 -->
      <view v-else-if="item.name === 'orderEntry'" class="diy-entry" :class="item.style === 'card' ? 'card' : 'button'">
        <button class="entry-btn" @click="$emit('order')">{{ item.title || $t('开始点餐') }}</button>
      </view>

      <!-- 分隔线 -->
      <view v-else-if="item.name === 'blankLine'" class="diy-blank"></view>
    </block>
  </view>
</template>

<script>
export default {
  name: 'cateringDiyHomeRenderer',
  props: {
    nodes: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    dishes: { type: Array, default: () => [] },
    tableName: { type: String, default: '' },
  },
  computed: {
    shownNodes() {
      return (this.nodes || []).filter((n) => n && !n.isHide);
    },
  },
  methods: {
    bannerImgs(item) {
      const list = item.imgList || item.list || [];
      return list.filter((i) => i && i.imgUrl);
    },
    hotList(item) {
      const limit = Number(item.limit) || 6;
      const list = (this.dishes || []).slice();
      list.sort((a, b) => Number(b.sales || 0) - Number(a.sales || 0));
      return list.slice(0, limit);
    },
  },
};
</script>

<style lang="scss" scoped>
.diy-home {
  padding-bottom: 24rpx;
}
.diy-banner {
  margin: 16rpx 24rpx 0;
  border-radius: 16rpx;
  overflow: hidden;
  background: linear-gradient(135deg, #ffb36b, #ff7e5f);
  .banner-swiper, .banner-img {
    width: 100%;
    height: 260rpx;
  }
  .banner-placeholder {
    height: 180rpx;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 32rpx;
    font-weight: 600;
  }
}
.diy-card {
  margin: 20rpx 24rpx 0;
  background: #fff;
  border-radius: 16rpx;
  padding: 24rpx;
  .diy-title {
    font-size: 30rpx;
    font-weight: 600;
    margin-bottom: 16rpx;
  }
}
.table-info {
  .ti-name {
    font-size: 36rpx;
    font-weight: 700;
  }
  .ti-desc {
    margin-top: 8rpx;
    font-size: 24rpx;
    color: #909399;
  }
}
.diy-notice {
  margin: 20rpx 24rpx 0;
  background: #fff7e8;
  border-radius: 12rpx;
  padding: 16rpx 20rpx;
  font-size: 24rpx;
  display: flex;
  .notice-tag {
    color: #d46b08;
    font-weight: 600;
    margin-right: 12rpx;
    flex-shrink: 0;
  }
  .notice-text {
    color: #874d00;
  }
}
.cate-grid {
  display: flex;
  flex-wrap: wrap;
  .cate-cell {
    width: 25%;
    text-align: center;
    padding: 18rpx 0;
    font-size: 26rpx;
    color: #303133;
    background: #f7f8fa;
    border-radius: 12rpx;
    margin: 0 12rpx 12rpx 0;
    box-sizing: border-box;
    &:nth-child(4n) {
      margin-right: 0;
    }
  }
}
.hot-grid {
  display: flex;
  flex-wrap: wrap;
  .hot-item {
    width: calc(50% - 10rpx);
    background: #f7f8fa;
    border-radius: 12rpx;
    padding: 16rpx;
    margin: 0 10rpx 10rpx 0;
    box-sizing: border-box;
    display: flex;
    justify-content: space-between;
    align-items: center;
    &:nth-child(2n) {
      margin-right: 0;
    }
  }
  &.list .hot-item {
    width: 100%;
    margin-right: 0;
  }
  .hot-name {
    font-size: 26rpx;
  }
  .hot-price {
    color: #e93323;
    font-weight: 600;
    margin-top: 6rpx;
    font-size: 26rpx;
  }
  .hot-add {
    width: 52rpx;
    height: 52rpx;
    border-radius: 50%;
    background: #e93323;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 34rpx;
  }
  .hot-soldout {
    color: #c0c4cc;
    font-size: 22rpx;
  }
}
.diy-entry {
  margin: 24rpx 24rpx 0;
  .entry-btn {
    background: #e93323;
    color: #fff;
    border-radius: 44rpx;
    font-size: 30rpx;
  }
  &.card {
    background: #fff;
    border-radius: 16rpx;
    padding: 24rpx;
  }
}
.diy-blank {
  height: 20rpx;
}
</style>
