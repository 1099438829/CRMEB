<template>
  <div class="ivu-mt" :class="prefix">
    <Card :bordered="false" dis-hover title="点餐首页装修（联动商城 DIY 配置，模板独立）">
      <Row :gutter="16" class="mb15">
        <Col span="16">
          <Alert show-icon class="mb15">
            参考后台 app 装修交互：左侧组件库点击添加，中间手机预览支持排序/删除/隐藏，右侧编辑组件属性；保存后顾客点餐首页按模板渲染，未配置时自动回退内置默认界面。
          </Alert>
        </Col>
        <Col span="8" class="tr">
          <i-switch v-model="isShow" size="large" class="mr15">
            <span slot="open">启用</span><span slot="close">停用</span>
          </i-switch>
          <Button type="primary" :loading="saving" @click="save">保存装修</Button>
          <Button class="ml10" :loading="resetting" @click="reset">恢复默认</Button>
        </Col>
      </Row>
      <Row :gutter="16">
        <!-- 组件库 -->
        <Col span="5">
          <div class="panel-title">组件库</div>
          <div v-for="(label, key) in components" :key="key" class="comp-item" @click="addComponent(key, label)">
            <Icon type="md-add" /> {{ label }}
            <span v-if="countOf(key) > 0" class="comp-count">已加 {{ countOf(key) }}</span>
          </div>
        </Col>
        <!-- 手机预览 -->
        <Col span="9">
          <div class="panel-title">手机预览（点选中编辑，箭头排序）</div>
          <div class="phone">
            <div class="phone-head">点餐首页</div>
            <div class="phone-body">
              <div
                v-for="(item, index) in value"
                :key="index"
                class="phone-node"
                :class="{ active: activeIndex === index, hidden: item.isHide }"
                @click="activeIndex = index"
              >
                <div class="node-bar">
                  <span>{{ compLabel(item.name) }}{{ item.title ? ' · ' + item.title : '' }}</span>
                  <span class="node-ops">
                    <a @click.stop="move(index, -1)">上移</a>
                    <a @click.stop="move(index, 1)">下移</a>
                    <a @click.stop="toggleHide(index)">{{ item.isHide ? '显示' : '隐藏' }}</a>
                    <a class="danger" @click.stop="removeAt(index)">删除</a>
                  </span>
                </div>
                <!-- 轻量预览 -->
                <div class="node-preview">
                  <template v-if="item.name === 'banner'">
                    <div class="preview-banner">{{ (item.imgList || []).length ? (item.imgList.length + ' 张轮播图') : '默认门店横幅' }}</div>
                  </template>
                  <template v-else-if="item.name === 'notice'">
                    <div class="preview-notice">📢 {{ item.content || '公告内容' }}</div>
                  </template>
                  <template v-else-if="item.name === 'tableInfo'">
                    <div class="preview-table">桌台号 · 就餐人数（自动读取）</div>
                  </template>
                  <template v-else-if="item.name === 'cateNav'">
                    <div class="preview-cate">分类导航（自动取菜单分类）</div>
                  </template>
                  <template v-else-if="item.name === 'hotDishes'">
                    <div class="preview-hot">热销菜品 Top {{ item.limit || 6 }}（自动取销量）</div>
                  </template>
                  <template v-else-if="item.name === 'orderEntry'">
                    <div class="preview-entry">{{ item.title || '开始点餐' }}</div>
                  </template>
                  <template v-else>
                    <div class="preview-line">— 分隔 —</div>
                  </template>
                </div>
              </div>
              <div v-if="!value.length" class="phone-empty">暂无组件，请从左侧添加</div>
            </div>
          </div>
        </Col>
        <!-- 属性编辑 -->
        <Col span="10">
          <div class="panel-title">组件属性</div>
          <div v-if="current">
            <Form :label-width="100" class="prop-form">
              <FormItem label="组件类型">
                <Input :value="compLabel(current.name)" disabled />
              </FormItem>
              <FormItem label="标题">
                <Input v-model="current.title" placeholder="展示标题" />
              </FormItem>
              <FormItem v-if="current.name === 'notice'" label="公告内容">
                <Input v-model="current.content" type="textarea" :rows="3" placeholder="公告文案" />
              </FormItem>
              <FormItem v-if="current.name === 'hotDishes'" label="展示数量">
                <InputNumber v-model="current.limit" :min="1" :max="20"></InputNumber>
              </FormItem>
              <FormItem v-if="current.name === 'hotDishes'" label="布局">
                <Select v-model="current.layout" style="width: 160px">
                  <Option value="grid">网格</Option>
                  <Option value="list">列表</Option>
                </Select>
              </FormItem>
              <FormItem v-if="current.name === 'orderEntry'" label="按钮样式">
                <Select v-model="current.style" style="width: 160px">
                  <Option value="button">大按钮</Option>
                  <Option value="card">卡片</Option>
                </Select>
              </FormItem>
              <FormItem v-if="current.name === 'banner'" label="轮播图片">
                <div v-for="(img, i) in current.imgList" :key="i" class="img-row">
                  <Input v-model="img.imgUrl" placeholder="图片地址（组件结构与商城 DIY 一致）" />
                  <a class="danger ml10" @click="removeImg(i)">删除</a>
                </div>
                <Button size="small" class="mt5" @click="addImg">+ 添加图片</Button>
              </FormItem>
              <FormItem v-if="current.name === 'banner'" label="背景色">
                <Input v-model="current.bgColor" placeholder="如 #FFF7E8（可空）" />
              </FormItem>
            </Form>
          </div>
          <div v-else class="tips">点击中间预览中的组件进行编辑</div>
        </Col>
      </Row>
    </Card>
  </div>
</template>

<script>
import { cateringDiyHomeApi, cateringSaveDiyHomeApi, cateringResetDiyHomeApi } from '@/api/catering';

const DEFAULT_NODE = {
  banner: () => ({ name: 'banner', title: '门店横幅', imgList: [], bgColor: '' }),
  notice: () => ({ name: 'notice', title: '公告', content: '' }),
  tableInfo: () => ({ name: 'tableInfo', title: '桌台信息' }),
  cateNav: () => ({ name: 'cateNav', title: '分类导航' }),
  hotDishes: () => ({ name: 'hotDishes', title: '热销菜品', limit: 6, layout: 'grid' }),
  orderEntry: () => ({ name: 'orderEntry', title: '开始点餐', style: 'button' }),
  blankLine: () => ({ name: 'blankLine', title: '分隔线' }),
};

export default {
  data() {
    return {
      prefix: 'catering-diy',
      components: {},
      value: [],
      isShow: true,
      activeIndex: -1,
      saving: false,
      resetting: false,
    };
  },
  computed: {
    current() {
      return this.value[this.activeIndex] || null;
    },
  },
  created() {
    this.load();
  },
  methods: {
    load() {
      cateringDiyHomeApi()
        .then((res) => {
          const d = res.data || {};
          this.components = d.components || {};
          this.value = Array.isArray(d.value) ? d.value : [];
          this.isShow = !!d.is_show;
          this.activeIndex = this.value.length ? 0 : -1;
        })
        .catch((err) => this.$Message.error((err && (err.msg || err.message)) || '加载失败'));
    },
    compLabel(name) {
      return this.components[name] || name;
    },
    countOf(key) {
      return this.value.filter((v) => v.name === key).length;
    },
    addComponent(key) {
      const factory = DEFAULT_NODE[key];
      if (!factory) return;
      this.value.push(factory());
      this.activeIndex = this.value.length - 1;
    },
    move(index, dir) {
      const to = index + dir;
      if (to < 0 || to >= this.value.length) return;
      const arr = this.value;
      [arr[index], arr[to]] = [arr[to], arr[index]];
      this.activeIndex = to;
    },
    toggleHide(index) {
      this.$set(this.value[index], 'isHide', !this.value[index].isHide);
    },
    removeAt(index) {
      this.value.splice(index, 1);
      this.activeIndex = Math.min(this.activeIndex, this.value.length - 1);
    },
    addImg() {
      if (!this.current.imgList) this.$set(this.current, 'imgList', []);
      this.current.imgList.push({ imgUrl: '' });
    },
    removeImg(i) {
      this.current.imgList.splice(i, 1);
    },
    save() {
      this.saving = true;
      cateringSaveDiyHomeApi({ value: this.value, is_show: this.isShow ? 1 : 0 })
        .then(() => {
          this.$Message.success('装修已保存，顾客点餐首页即时生效');
          this.load();
        })
        .catch((err) => this.$Message.error((err && (err.msg || err.message)) || '保存失败'))
        .finally(() => (this.saving = false));
    },
    reset() {
      this.$Modal.confirm({
        title: '恢复默认装修',
        content: '将覆盖当前点餐首页模板，确定恢复为内置默认结构？',
        onOk: () => {
          this.resetting = true;
          cateringResetDiyHomeApi()
            .then((res) => {
              const d = res.data || {};
              this.value = Array.isArray(d.value) ? d.value : [];
              this.isShow = !!d.is_show;
              this.$Message.success('已恢复默认装修');
            })
            .catch((err) => this.$Message.error((err && (err.msg || err.message)) || '恢复失败'))
            .finally(() => (this.resetting = false));
        },
      });
    },
  },
};
</script>

<style scoped lang="stylus">
.catering-diy
  .panel-title
    font-weight 600
    margin-bottom 10px
  .comp-item
    border 1px solid #e4e7ed
    border-radius 4px
    padding 8px 12px
    margin-bottom 8px
    cursor pointer
    &:hover
      border-color #2d8cf0
      color #2d8cf0
    .comp-count
      float right
      color #808695
      font-size 12px
  .phone
    border 6px solid #333
    border-radius 24px
    min-height 480px
    background #f5f5f5
    overflow hidden
    .phone-head
      background #333
      color #fff
      text-align center
      padding 6px
      font-size 12px
    .phone-body
      padding 8px
    .phone-empty
      text-align center
      color #999
      padding 60px 0
  .phone-node
    background #fff
    border 1px solid #eee
    border-radius 6px
    margin-bottom 8px
    cursor pointer
    &.active
      border-color #2d8cf0
      box-shadow 0 0 0 2px rgba(45,140,240,.15)
    &.hidden
      opacity .45
    .node-bar
      display flex
      justify-content space-between
      font-size 12px
      color #666
      padding 4px 8px
      border-bottom 1px dashed #eee
      .node-ops a
        margin-left 6px
        color #2d8cf0
        &.danger
          color #ed4014
    .node-preview
      padding 8px
      font-size 12px
      color #333
    .preview-banner
      background #ffd9a0
      border-radius 4px
      text-align center
      padding 26px 0
    .preview-notice
      background #fff7e8
      border-radius 4px
      padding 6px 8px
    .preview-table, .preview-cate, .preview-hot
      border 1px dashed #ddd
      border-radius 4px
      padding 10px
      text-align center
      color #888
    .preview-entry
      background #e93323
      color #fff
      text-align center
      border-radius 20px
      padding 8px 0
    .preview-line
      text-align center
      color #ccc
  .prop-form
    background #fff
    border 1px solid #eee
    border-radius 4px
    padding 12px
  .img-row
    display flex
    align-items center
    margin-bottom 6px
  .danger
    color #ed4014
  .tips
    color #999
    padding 20px 0
    text-align center
  .tr
    text-align right
</style>
