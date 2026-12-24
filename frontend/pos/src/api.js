import axios from 'axios';

/**
 * POS API：所有请求打到 /adminapi/catering/pos/*
 * 终端绑定信息（server / token / store_id / terminal_id）存 localStorage
 */
export function getTerminal() {
  try {
    return JSON.parse(localStorage.getItem('catering_pos_terminal') || '{}');
  } catch (e) {
    return {};
  }
}

export function setTerminal(info) {
  localStorage.setItem('catering_pos_terminal', JSON.stringify(info || {}));
}

const http = axios.create({ timeout: 15000 });

http.interceptors.request.use((config) => {
  const t = getTerminal();
  const server = (t.server || '').replace(/\/+$/, '');
  config.baseURL = server ? server + '/adminapi/catering/pos' : '/adminapi/catering/pos';
  config.headers['Authori-zation'] = 'Bearer ' + (t.token || '');
  return config;
});

http.interceptors.response.use(
  (res) => {
    const d = res.data;
    if (d && d.status !== undefined && Number(d.status) === 200) return d;
    if (d && d.status !== undefined) return Promise.reject(new Error(d.msg || '请求失败'));
    return d;
  },
  (err) => Promise.reject(err)
);

const sid = () => getTerminal().store_id || 0;
const tid = () => getTerminal().terminal_id || 0;

export default {
  // 桌台与订单
  tables: () => http.get('/tables', { params: { store_id: sid() } }),
  orders: (params) => http.get('/orders', { params: { store_id: sid(), ...params } }),
  createOrder: (data) => http.post('/orders', { store_id: sid(), terminal_id: tid(), ...data }),
  addRound: (orderNo, items) => http.post(`/orders/${orderNo}/rounds`, { items }),
  voidItem: (orderNo, data) => http.post(`/orders/${orderNo}/void_item`, data),
  acceptOrder: (orderNo) => http.post(`/orders/${orderNo}/accept`),
  readyOrder: (orderNo) => http.post(`/orders/${orderNo}/ready`),
  holdOrder: (orderNo) => http.post(`/orders/${orderNo}/hold`),
  resumeOrder: (orderNo) => http.post(`/orders/${orderNo}/resume`),
  splitOrder: (orderNo, moves) => http.post(`/orders/${orderNo}/split`, { moves }),
  unsplitOrder: (orderNo) => http.post(`/orders/${orderNo}/unsplit`),

  // 结账收款
  checkout: (orderNo, couponPrice) => http.post(`/orders/${orderNo}/checkout`, { coupon_price: couponPrice || '0.00' }),
  cancelCheckout: (orderNo) => http.delete(`/orders/${orderNo}/checkout`),
  pay: (orderNo, data) => http.post(`/orders/${orderNo}/payments`, { terminal_id: tid(), ...data }),
  paymentResult: (paymentNo) => http.get(`/payments/${paymentNo}`),
  closePayment: (paymentNo) => http.post(`/payments/${paymentNo}/close`),
  refund: (orderNo, data) => http.post(`/orders/${orderNo}/refunds`, data),

  // 打印
  printJobs: () => http.get('/print_jobs', { params: { store_id: sid() } }),
  retryPrint: (id) => http.post(`/print_jobs/${id}/retry`),
  reprint: (orderNo) => http.post(`/orders/${orderNo}/reprint`),

  // 交班
  openShift: (data) => http.post('/shifts/open', { store_id: sid(), terminal_id: tid(), ...data }),
  currentShift: () => http.get('/shifts/current', { params: { store_id: sid(), terminal_id: tid() } }),
  closeShift: (data) => http.post('/shifts/close', { store_id: sid(), terminal_id: tid(), ...data }),

  // 团购券
  queryVoucher: (data) => http.post('/vouchers/query', { store_id: sid(), ...data }),
  redeemVoucher: (data) => http.post('/vouchers/redeem', { store_id: sid(), ...data }),

  // 授权码
  verifyPin: (pin) => http.post('/staff/verify_pin', { store_id: sid(), pin }),

  // 菜单（复用后台门店菜单接口 /adminapi/catering/menu）
  menu: () => {
    const server = (getTerminal().server || '').replace(/\/+$/, '');
    return axios
      .get((server || '') + '/adminapi/catering/menu', {
        params: { store_id: sid() },
        headers: { 'Authori-zation': 'Bearer ' + (getTerminal().token || '') },
        timeout: 15000,
      })
      .then((r) => (r.data && r.data.status !== undefined && Number(r.data.status) !== 200 ? Promise.reject(new Error(r.data.msg || '菜单加载失败')) : r.data));
  },
};
