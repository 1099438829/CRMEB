// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
// 餐饮点餐与商家管店 API（对应 backend/modules/product/catering 路由 /api/catering/*）

import request from '@/utils/request.js';

// ============ 顾客点餐 ============

/** 解析桌码 code 格式：store_id-table_id-qr_version */
export function cateringScanApi(code) {
  return request.get('catering/scan', { code });
}

/** 门店菜单与估清 */
export function cateringMenuApi(storeId) {
  return request.get('catering/menu', { store_id: storeId });
}

/** 下单（堂食/自提） */
export function cateringCreateOrderApi(data) {
  return request.post('catering/orders', data);
}

/** 订单详情 */
export function cateringOrderDetailApi(orderNo) {
  return request.get(`catering/orders/${orderNo}`);
}

/** 取消未支付订单 */
export function cateringCancelOrderApi(orderNo) {
  return request.post(`catering/orders/${orderNo}/cancel`);
}

// ============ 商家小程序管店 ============

/** 门店订单列表 */
export function cateringStaffOrdersApi(data) {
  return request.get('catering/staff/orders', data);
}

export function cateringStaffAcceptApi(orderNo) {
  return request.post(`catering/staff/orders/${orderNo}/accept`);
}

export function cateringStaffRejectApi(orderNo, reason) {
  return request.post(`catering/staff/orders/${orderNo}/reject`, { reason });
}

export function cateringStaffReadyApi(orderNo) {
  return request.post(`catering/staff/orders/${orderNo}/ready`);
}

export function cateringStaffVoidItemApi(orderNo, data) {
  return request.post(`catering/staff/orders/${orderNo}/void_item`, data);
}

export function cateringStaffRefundApi(orderNo, data) {
  return request.post(`catering/staff/orders/${orderNo}/refunds`, data);
}

/** 桌台状态 */
export function cateringStaffTablesApi() {
  return request.get('catering/staff/tables');
}

/** 今日营收卡片 */
export function cateringStaffTodayApi() {
  return request.get('catering/staff/today');
}

/** 快速估清 */
export function cateringStaffSoldoutApi(data) {
  return request.post('catering/staff/soldout', data);
}

/** 点餐首页 DIY 装修数据（模板与渲染独立于商城首页） */
export function cateringDiyHomeApi() {
  return request.get('catering/diy_home');
}
