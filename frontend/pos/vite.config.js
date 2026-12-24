import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

// POS 以终端方式运行：Electron 内直接加载构建产物；
// 纯浏览器预览时通过 VITE_PROXY_TARGET 将 /adminapi 代理到后端
export default defineConfig({
  plugins: [vue()],
  base: './',
  server: {
    host: true,
    port: 5180,
    proxy: {
      '/adminapi': {
        target: process.env.VITE_PROXY_TARGET || 'http://127.0.0.1:8080',
        changeOrigin: true,
      },
    },
  },
  build: {
    outDir: 'dist',
  },
});
