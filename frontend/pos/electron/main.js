// Electron 主进程：POS 以全屏终端方式运行
// 开发：npm run electron:dev（先起 vite dev server 再加载）
// 生产：npm run electron:build（加载 dist 构建产物）
const { app, BrowserWindow, session } = require('electron');
const path = require('path');

const DEV_URL = process.env.POS_DEV_URL || 'http://127.0.0.1:5180';

function createWindow() {
  const win = new BrowserWindow({
    width: 1280,
    height: 800,
    autoHideMenuBar: true,
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
    },
  });

  if (process.env.POS_DEV) {
    win.loadURL(DEV_URL);
  } else {
    win.loadFile(path.join(__dirname, '../dist/index.html'));
  }
}

app.whenReady().then(() => {
  // 允许 POS 页面访问业务后端（含 http 内网地址）
  session.defaultSession.webRequest.onHeadersReceived((details, callback) => {
    callback({ responseHeaders: details.responseHeaders });
  });
  createWindow();
  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow();
  });
});

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit();
});
