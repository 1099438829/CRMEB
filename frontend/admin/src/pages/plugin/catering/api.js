// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
// 餐饮插件 PC 后台 API（对应 backend/modules/product/catering 路由 /adminapi/catering/*）

import request from '@/libs/request';

// ============ 门店与桌台 ============

export function cateringStoresApi(data) {
  return request({ url: 'catering/stores', method: 'get', params: data });
}

export function cateringSaveStoreApi(data) {
  return request({ url: 'catering/stores', method: 'post', data });
}

export function cateringAreasApi(data) {
  return request({ url: 'catering/areas', method: 'get', params: data });
}

export function cateringSaveAreaApi(data) {
  return request({ url: 'catering/areas', method: 'post', data });
}

export function cateringDeleteAreaApi(id, storeId) {
  return request({ url: `catering/areas/${id}`, method: 'delete', params: { store_id: storeId } });
}

export function cateringTablesApi(data) {
  return request({ url: 'catering/tables', method: 'get', params: data });
}

export function cateringSaveTableApi(data) {
  return request({ url: 'catering/tables', method: 'post', data });
}

export function cateringDeleteTableApi(id, storeId) {
  return request({ url: `catering/tables/${id}`, method: 'delete', params: { store_id: storeId } });
}

export function cateringResetQrcodeApi(id) {
  return request({ url: `catering/tables/${id}/qrcode`, method: 'post' });
}

export function cateringOpenSessionApi(data) {
  return request({ url: 'catering/sessions', method: 'post', data });
}

export function cateringTransferSessionApi(id, data) {
  return request({ url: `catering/sessions/${id}/transfer`, method: 'post', data });
}

export function cateringMergeSessionApi(data) {
  return request({ url: 'catering/sessions/merge', method: 'post', data });
}

export function cateringCloseSessionApi(id) {
  return request({ url: `catering/sessions/${id}/close`, method: 'post' });
}

export function cateringTableCleanedApi(id) {
  return request({ url: `catering/tables/${id}/cleaned`, method: 'post' });
}

// ============ 菜品与估清 ============

export function cateringMenuApi(data) {
  return request({ url: 'catering/menu', method: 'get', params: data });
}

export function cateringSaveDishExtApi(data) {
  return request({ url: 'catering/dishes/ext', method: 'post', data });
}

export function cateringSaveOptionGroupApi(data) {
  return request({ url: 'catering/option_groups', method: 'post', data });
}

export function cateringSaveStationApi(data) {
  return request({ url: 'catering/stations', method: 'post', data });
}

export function cateringSoldoutApi(data) {
  return request({ url: 'catering/soldout', method: 'post', data });
}

// ============ 设备 ============

export function cateringPrintersApi(data) {
  return request({ url: 'catering/printers', method: 'get', params: data });
}

export function cateringSavePrinterApi(data) {
  return request({ url: 'catering/printers', method: 'post', data });
}

export function cateringSpeakersApi(data) {
  return request({ url: 'catering/speakers', method: 'get', params: data });
}

export function cateringSaveSpeakerApi(data) {
  return request({ url: 'catering/speakers', method: 'post', data });
}

export function cateringTestSpeakerApi(id) {
  return request({ url: `catering/speakers/${id}/test`, method: 'post' });
}

export function cateringAnnouncesApi(data) {
  return request({ url: 'catering/announces', method: 'get', params: data });
}

// ============ 平台 ============

export function cateringPlatformShopsApi(data) {
  return request({ url: 'catering/platform_shops', method: 'get', params: data });
}

export function cateringSavePlatformShopApi(data) {
  return request({ url: 'catering/platform_shops', method: 'post', data });
}

export function cateringSyncProductsApi(data) {
  return request({ url: 'catering/platform_products/sync', method: 'post', data });
}

export function cateringVouchersApi(data) {
  return request({ url: 'catering/vouchers', method: 'get', params: data });
}

export function cateringReverseVoucherApi(data) {
  return request({ url: 'catering/vouchers/reverse', method: 'post', data });
}

// ============ 点餐首页装修 ============

export function cateringDiyHomeApi() {
  return request({ url: 'catering/diy_home', method: 'get' });
}

export function cateringSaveDiyHomeApi(data) {
  return request({ url: 'catering/diy_home', method: 'post', data });
}

export function cateringResetDiyHomeApi() {
  return request({ url: 'catering/diy_home/reset', method: 'post' });
}

// ============ 报表 ============

export function cateringDashboardApi(data) {
  return request({ url: 'catering/dashboard', method: 'get', params: data });
}

export function cateringShiftsApi(data) {
  return request({ url: 'catering/shifts', method: 'get', params: data });
}
