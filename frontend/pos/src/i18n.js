import { reactive } from 'vue';

/**
 * POS 轻量多语言（zh-CN / en-US）
 * 字典 key 式；语言选择持久化到 localStorage，顶栏可切换
 */
const messages = {
  'zh-CN': {
    appTitle: '餐饮 POS 收银台', shiftNo: '班次 {no}', noShift: '未开班', refreshShift: '刷新班次', unbind: '解绑终端',
    navTables: '桌台', navOrder: '点单', navDelivery: '外卖', navPrint: '打印', navShift: '交班',
    bindTitle: 'POS 终端绑定', serverAddr: '服务器地址：', serverHint: '留空使用当前地址，如 https://shop.example.com',
    adminToken: '后台令牌：', tokenHint: '管理员登录令牌（Bearer）', storeId: '门店ID：', terminalNo: '终端编号：',
    storeName: '门店名称：', storeNameHint: '显示用，可留空', bindEnter: '绑定并进入', bindOk: '绑定成功',
    bindFail: '绑定失败：令牌或门店无效', connFail: '连接失败：', needToken: '请填写令牌与门店ID',
    tokenTip: '令牌获取：PC 后台登录后从请求头 Authori-zation 复制；终端绑定后端到端校验门店范围。',
    takeawayOrder: '自提/外带订单', clearTable: '清台', cleaned: '清台完成', refresh: '刷新', free: '空闲', dining: '就餐中', toClean: '待清台',
    openTableConfirm: '开台「{name}」并开始点单？', openTableTitle: '开台', clearConfirm: '确认「{name}」清台？',
    cleanedOk: '已标记', noTables: '暂无桌台，请在 PC 后台维护区域与桌台', tableNeedClean: '该桌待清台', clearedOk: '已清台',
    backTables: '返回桌台', currentOrder: '当前订单', notOpened: '未开单', emptyCartHint: '点选左侧菜品加入',
    totalLabel: '合计：', placeOrAdd: '下单/加菜', createOrder: '创建订单', hold: '挂单', checkout: '结账',
    accept: '接单', serve: '出餐', reprint: '补打小票', noDishes: '暂无菜品', dishSoldout: '该菜品已估清', soldoutTag: '已估清',
    orderPlaced: '已下单并发送后厨打印', heldOk: '已挂单', acceptedOk: '已接单', servedOk: '已出餐', reprintQueued: '补打任务已发送',
    checkoutTitle: '结账', orderNoLabel: '订单号', orderTotal: '订单总额', discount: '优惠', payable: '应收',
    paidLabel: '已收', remainingLabel: '待收', payMethod: '支付方式：', cash: '现金', qrPay: '付款码', voucher: '团购券',
    amountLabel: '金额：', cashTendered: '收现：', sameAsAmount: '默认同金额', authCodeLabel: '付款码：',
    authCodeHint: '顾客付款码/二维码内容', voucherPlatform: '券平台：', voucherCodeLabel: '券码：', voucherCodeHint: '团购券码',
    checkVoucher: '查券', redeemDeduct: '核销并抵扣', collect: '收款', cancelCheckout: '取消结账', refund: '退款',
    paymentNo: '分笔号', channelCol: '渠道', amountCol: '金额', statusCol: '状态', queryBtn: '查单', voidBtn: '撤销',
    paidFull: '已收齐，订单完成', refundTitle: '退款', refundAmount: '退款金额：', reasonLabel: '原因：',
    confirmRefund: '确认退款', amountPositive: '金额需大于 0', refundPositive: '退款金额需大于 0',
    collectOk: '收款成功', initiated: '已发起，等待支付结果', changeMsg: '找零 ¥{n}', voidConfirm: '撤销该分笔收款？',
    voided: '已撤销', checkoutCanceled: '已取消结账', voucherInvalid: '券码无效', voucherValid: '券有效：{title} 面额 ¥{v}',
    pickPlatformCode: '请选择券平台并输入券码', refundSubmitted: '退款已提交', refundPending: '（渠道处理中转人工跟进）',
    shiftTitle: '当前班次', shiftNoLabel: '班次号', openingCash: '备用金', openTime: '开班时间',
    totalCollected: '收款合计', expectedCash: '现金应收', shiftStatus: '状态', inProgress: '进行中', closed: '已交班',
    noShiftDesc: '当前未开班', openShift: '开班', countedCash: '实点现金：', countCashHint: '清点钱箱现金',
    remarkLabel: '备注：', closeShift: '交班结算', openShiftOk: '已开班', closeConfirmTitle: '交班结算',
    closeConfirmMsg: '确认交班？交班后本班次不再收款。', closedDiff: '已交班，现金差异 ¥{n}',
    toAccept: '待接单', preparing: '制作中', readyPickup: '待取餐', deliveryTag: '外卖',
    remarkLine: '备注：', noOrders: '暂无订单', rejectTitle: '拒单', rejectPlaceholder: '如：食材估清',
    rejectRecorded: '已记录拒单原因，请在平台侧同步拒单',
    printTip: '打印失败任务在此重试；补打在点单页按订单操作。', jobId: '任务ID', orderNoCol: '订单号', typeCol: '类型',
    errorCol: '错误', timeCol: '时间', retry: '重试', noPrintIssues: '无打印异常', requeued: '已重新入队',
    kitchenJob: '后厨单', checkoutJob: '结账小票', voidJob: '退菜单', reprintJob: '补打', receiptJob: '小票',
    cancelBtn: '取消', douyin: '抖音团购', taobao: '淘宝团购', dianping: '大众点评', dineIn: '堂食', pickupType: '自提', orderWord: '订单', receiptSent: '小票已出',
    rejectByStore: '商家拒单', required: '必选', balancePay: '余额', redeemOk: '核销成功', storeWord: '门店', categoryWord: '分类', voidShort: '退', actionsCol: '操作', pendingPrint: '待打印', printingState: '打印中',
    paySuccess: '成功', payingState: '处理中', payFailed: '失败', payUnknown: '未知', payClosed: '已关闭',
  },
  'en-US': {
    appTitle: 'Catering POS', shiftNo: 'Shift {no}', noShift: 'No active shift', refreshShift: 'Refresh Shift', unbind: 'Unbind',
    navTables: 'Tables', navOrder: 'Order', navDelivery: 'Delivery', navPrint: 'Print', navShift: 'Shift',
    bindTitle: 'POS Terminal Binding', serverAddr: 'Server URL:', serverHint: 'Leave empty to use current origin, e.g. https://shop.example.com',
    adminToken: 'Admin Token:', tokenHint: 'Admin login token (Bearer)', storeId: 'Store ID:', terminalNo: 'Terminal No.:',
    storeName: 'Store Name:', storeNameHint: 'Display only, optional', bindEnter: 'Bind & Enter', bindOk: 'Bound successfully',
    bindFail: 'Binding failed: invalid token or store', connFail: 'Connection failed: ', needToken: 'Token and store ID are required',
    tokenTip: 'How to get a token: sign in to the admin console and copy the Authori-zation header; store scope is verified server-side.',
    takeawayOrder: 'Pickup / Takeaway', clearTable: 'Clear', cleaned: 'Cleaned', refresh: 'Refresh', free: 'Free', dining: 'Dining', toClean: 'To clean',
    openTableConfirm: 'Open table "{name}" and start ordering?', openTableTitle: 'Open Table', clearConfirm: 'Clear table "{name}"?',
    cleanedOk: 'Marked', noTables: 'No tables. Configure areas and tables in the admin console.', tableNeedClean: 'Table needs cleaning', clearedOk: 'Table cleared',
    backTables: 'Back to Tables', currentOrder: 'Current Order', notOpened: 'Not opened', emptyCartHint: 'Select dishes from the left',
    totalLabel: 'Total: ', placeOrAdd: 'Place / Add Dishes', createOrder: 'Create Order', hold: 'Hold', checkout: 'Checkout',
    accept: 'Accept', serve: 'Serve', reprint: 'Reprint', noDishes: 'No dishes', dishSoldout: 'Dish is sold out', soldoutTag: 'Sold out',
    orderPlaced: 'Order placed; kitchen ticket sent', heldOk: 'Order held', acceptedOk: 'Accepted', servedOk: 'Served', reprintQueued: 'Reprint queued',
    checkoutTitle: 'Checkout', orderNoLabel: 'Order No.', orderTotal: 'Order Total', discount: 'Discount', payable: 'Payable',
    paidLabel: 'Paid', remainingLabel: 'Remaining', payMethod: 'Payment Method:', cash: 'Cash', qrPay: 'QR Payment', voucher: 'Voucher',
    amountLabel: 'Amount:', cashTendered: 'Cash Tendered:', sameAsAmount: 'Same as amount', authCodeLabel: 'Payment Code:',
    authCodeHint: 'Customer payment / QR code content', voucherPlatform: 'Platform:', voucherCodeLabel: 'Voucher Code:', voucherCodeHint: 'Group-buy voucher code',
    checkVoucher: 'Check', redeemDeduct: 'Redeem', collect: 'Collect', cancelCheckout: 'Cancel Checkout', refund: 'Refund',
    paymentNo: 'Payment No.', channelCol: 'Channel', amountCol: 'Amount', statusCol: 'Status', queryBtn: 'Query', voidBtn: 'Void',
    paidFull: 'Paid in full, order completed', refundTitle: 'Refund', refundAmount: 'Refund Amount:', reasonLabel: 'Reason:',
    confirmRefund: 'Confirm Refund', amountPositive: 'Amount must be greater than 0', refundPositive: 'Refund amount must be greater than 0',
    collectOk: 'Payment collected', initiated: 'Initiated, awaiting result', changeMsg: 'Change ¥{n}', voidConfirm: 'Void this payment?',
    voided: 'Voided', checkoutCanceled: 'Checkout canceled', voucherInvalid: 'Invalid voucher', voucherValid: 'Valid: {title}, face value ¥{v}',
    pickPlatformCode: 'Select a platform and enter the voucher code', refundSubmitted: 'Refund submitted', refundPending: ' (manual follow-up while channel processes)',
    shiftTitle: 'Current Shift', shiftNoLabel: 'Shift No.', openingCash: 'Opening Cash', openTime: 'Open Time',
    totalCollected: 'Total Collected', expectedCash: 'Expected Cash', shiftStatus: 'Status', inProgress: 'Open', closed: 'Closed',
    noShiftDesc: 'No active shift', openShift: 'Open Shift', countedCash: 'Counted Cash:', countCashHint: 'Count the cash drawer',
    remarkLabel: 'Remark:', closeShift: 'Close Shift', openShiftOk: 'Shift opened', closeConfirmTitle: 'Close Shift',
    closeConfirmMsg: 'Close this shift? No further payments will be accepted.', closedDiff: 'Shift closed, cash difference ¥{n}',
    toAccept: 'To Accept', preparing: 'Preparing', readyPickup: 'Ready for Pickup', deliveryTag: 'Delivery',
    remarkLine: 'Remark: ', noOrders: 'No orders', rejectTitle: 'Reject', rejectPlaceholder: 'e.g. ingredients sold out',
    rejectRecorded: 'Reject reason noted; please sync rejection on the platform side',
    printTip: 'Retry failed print jobs here; reprint per order on the order page.', jobId: 'Job ID', orderNoCol: 'Order No.', typeCol: 'Type',
    errorCol: 'Error', timeCol: 'Time', retry: 'Retry', noPrintIssues: 'No print issues', requeued: 'Requeued',
    kitchenJob: 'Kitchen', checkoutJob: 'Receipt', voidJob: 'Void', reprintJob: 'Reprint', receiptJob: 'Receipt',
    cancelBtn: 'Cancel', douyin: 'Douyin', taobao: 'Taobao', dianping: 'Dianping', dineIn: 'Dine-in', pickupType: 'Pickup', orderWord: 'Order', receiptSent: 'receipt sent',
    rejectByStore: 'Rejected by store', required: 'Required', balancePay: 'Balance', redeemOk: 'Redeemed', storeWord: 'Store', categoryWord: 'Category', voidShort: 'Void', actionsCol: 'Actions', pendingPrint: 'Pending', printingState: 'Printing',
    paySuccess: 'Success', payingState: 'Processing', payFailed: 'Failed', payUnknown: 'Unknown', payClosed: 'Closed',
  },
};

const state = reactive({
  locale: localStorage.getItem('catering_pos_locale') || 'zh-CN',
});

export function setLocale(locale) {
  state.locale = locale;
  localStorage.setItem('catering_pos_locale', locale);
}

export function getLocale() {
  return state.locale;
}

/** 翻译：支持 {name} 插值，缺失词条回退 key */
export function t(key, params) {
  const dict = messages[state.locale] || messages['zh-CN'];
  let text = dict[key] !== undefined ? dict[key] : (messages['zh-CN'][key] !== undefined ? messages['zh-CN'][key] : key);
  if (params) {
    Object.keys(params).forEach((k) => {
      text = text.replace(new RegExp('\\{' + k + '\\}', 'g'), String(params[k]));
    });
  }
  return text;
}
