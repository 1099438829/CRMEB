// +----------------------------------------------------------------------
// | CRMEB [ CRMEB赋能开发者，助力企业发展 ] |
// +----------------------------------------------------------------------
// 餐饮插件路由（routers.js 经 import.meta.glob('../pages/plugin/**/routes.js') 自动注册）
// auth 标识与后端 Installer::getMenuConfig 的 unique_auth 一一对应

import setting from '@/setting';
import Layout from '@/layout';
const routePre = setting.routePre;

export default [
  {
    path: routePre + '/catering/store',
    meta: { auth: ['admin-catering-store-index'], title: '餐饮门店', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_store_index',
        component: () => import('@/pages/plugin/catering/store/index'),
        meta: { auth: ['admin-catering-store-index'], title: '餐饮门店', keepAlive: true },
      },
    ],
  },
  {
    path: routePre + '/catering/tables',
    meta: { auth: ['admin-catering-tables-index'], title: '桌台区域', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_tables_index',
        component: () => import('@/pages/plugin/catering/store/tables'),
        meta: { auth: ['admin-catering-tables-index'], title: '桌台区域', keepAlive: true },
      },
    ],
  },
  {
    path: routePre + '/catering/dishes',
    meta: { auth: ['admin-catering-dishes-index'], title: '菜品管理', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_dishes_index',
        component: () => import('@/pages/plugin/catering/dishes/index'),
        meta: { auth: ['admin-catering-dishes-index'], title: '菜品管理', keepAlive: true },
      },
    ],
  },
  {
    path: routePre + '/catering/device',
    meta: { auth: ['admin-catering-device-index'], title: '餐饮设备', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_device_index',
        component: () => import('@/pages/plugin/catering/device/index'),
        meta: { auth: ['admin-catering-device-index'], title: '餐饮设备', keepAlive: true },
      },
    ],
  },
  {
    path: routePre + '/catering/platform',
    meta: { auth: ['admin-catering-platform-index'], title: '外卖与团购平台', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_platform_index',
        component: () => import('@/pages/plugin/catering/platform/index'),
        meta: { auth: ['admin-catering-platform-index'], title: '外卖与团购平台', keepAlive: true },
      },
    ],
  },
  {
    path: routePre + '/catering/diy',
    meta: { auth: ['admin-catering-diy-index'], title: '点餐首页装修', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_diy_index',
        component: () => import('@/pages/plugin/catering/diy/index'),
        meta: { auth: ['admin-catering-diy-index'], title: '点餐首页装修', keepAlive: true },
      },
    ],
  },
  {
    path: routePre + '/catering/report',
    meta: { auth: ['admin-catering-report-index'], title: '餐饮报表', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_report_index',
        component: () => import('@/pages/plugin/catering/report/index'),
        meta: { auth: ['admin-catering-report-index'], title: '餐饮报表', keepAlive: true },
      },
    ],
  },
  {
    path: routePre + '/catering/shifts',
    meta: { auth: ['admin-catering-shifts-index'], title: '班次记录', keepAlive: true },
    component: Layout,
    children: [
      {
        path: '',
        name: 'catering_shifts_index',
        component: () => import('@/pages/plugin/catering/report/shifts'),
        meta: { auth: ['admin-catering-shifts-index'], title: '班次记录', keepAlive: true },
      },
    ],
  },
];
