# 餐饮 POS 收银台（Vue3 + Vite + Electron）

CRMEB 餐饮插件的 POS 终端前端，对应后端路由前缀 `/adminapi/catering/pos/*`（POS 系列）与 `/adminapi/catering/*`（门店菜单、清台）。

## 功能

- 终端绑定：服务器地址 + 后台令牌 + 门店ID + 终端编号（本地保存，绑定即校验门店范围）
- 桌台总览：开台、进入点单、清台、清台完成
- 点单台：分类菜单、加菜/退菜、下单发后厨打印、挂单、接单、出餐、补打小票
- 结账：应收明细、现金/付款码/团购券混合收款、查单/撤销分笔、取消结账、退款
- 外卖：待接单/制作中/待取餐列表，接单、拒单、出餐（30 秒轮询）
- 打印异常：失败任务重试
- 交班：开班（备用金）、当前班次、交班结算（现金差异）

## 运行

```bash
npm install

# 浏览器开发调试（/adminapi 代理到 VITE_PROXY_TARGET，默认 http://127.0.0.1:8080）
VITE_PROXY_TARGET=http://后端地址 npm run dev

# 构建 + Electron 终端运行
npm run build && npx electron .

# Electron 开发模式
POS_DEV=1 npx electron .
```

## 说明

- 令牌获取：PC 后台登录后复制请求头 `Authori-zation: Bearer <token>`。
- 门店范围由后端 `StoreScopeMiddleware` 强制校验，越店访问会被拒绝。
- 小票打印由后端打印任务队列驱动（云打印/打印代理/驱动打印），POS 只负责重试与补打。
