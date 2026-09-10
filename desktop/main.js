const { app, BrowserWindow, shell, dialog } = require('electron');
const path = require('node:path');
const fs = require('node:fs');

const DEFAULT_APP_URL = 'https://stoqenta.oberoilvinginteriors.in/app/';
const RELEASES_URL = 'https://stoqenta.oberoilvinginteriors.in/wp-json/stoqenta/v1/releases';

async function checkForUpdates(window) {
  try {
    const response = await fetch(RELEASES_URL, { signal: AbortSignal.timeout(8000) });
    if (!response.ok) return;
    const releases = await response.json();
    const platform = process.platform === 'win32' ? 'windows' : process.platform === 'darwin' ? 'macos' : null;
    const release = platform ? releases[platform] : null;
    if (!release?.available || !release.url || release.version === app.getVersion()) return;
    const result = await dialog.showMessageBox(window, { type: 'info', title: 'Stoqenta update available', message: `Stoqenta ${release.version} is ready`, detail: release.notes || 'Install the latest version for improvements and fixes.', buttons: ['Download update', 'Later'], defaultId: 0, cancelId: 1 });
    if (result.response === 0) await shell.openExternal(release.url);
  } catch (_) {
    // Update checks must never prevent the inventory workspace from opening.
  }
}

function getConfiguredUrl() {
  if (process.env.STOQENTA_APP_URL) {
    return process.env.STOQENTA_APP_URL;
  }

  const configPath = path.join(app.getPath('userData'), 'config.json');
  try {
    const config = JSON.parse(fs.readFileSync(configPath, 'utf8'));
    if (typeof config.appUrl === 'string' && /^https?:\/\//i.test(config.appUrl)) {
      return config.appUrl;
    }
  } catch (error) {
    if (error.code !== 'ENOENT') {
      console.warn('Could not read desktop configuration:', error.message);
    }
  }

  return DEFAULT_APP_URL;
}

function createWindow() {
  const appUrl = getConfiguredUrl();
  const allowedOrigin = new URL(appUrl).origin;
  const window = new BrowserWindow({
    width: 1440,
    height: 920,
    minWidth: 1024,
    minHeight: 700,
    show: false,
    backgroundColor: '#f4f7ff',
    icon: path.join(__dirname, 'assets', 'stoqenta-icon.png'),
    title: 'Stoqenta',
    autoHideMenuBar: true,
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
      webSecurity: true
    }
  });

  const loadApplication = () => window.loadFile(path.join(__dirname, 'welcome.html'), {
    query: { appUrl }
  });

  window.once('ready-to-show', () => window.show());
  window.once('ready-to-show', () => { void checkForUpdates(window); });
  window.webContents.setWindowOpenHandler(({ url }) => {
    const target = new URL(url);
    if (target.origin === allowedOrigin) {
      window.loadURL(url);
    } else if (target.protocol === 'https:') {
      shell.openExternal(url);
    }
    return { action: 'deny' };
  });
  window.webContents.on('will-navigate', (event, url) => {
    const target = new URL(url);
    if (target.protocol === 'file:' || target.origin === allowedOrigin) return;
    event.preventDefault();
    if (target.protocol === 'https:') shell.openExternal(url);
  });
  window.webContents.on('did-fail-load', (_event, errorCode, _description, validatedUrl, isMainFrame) => {
    if (isMainFrame && errorCode !== -3 && validatedUrl !== '') {
      window.loadFile(path.join(__dirname, 'offline.html'), { query: { appUrl } });
    }
  });

  loadApplication();
}

app.whenReady().then(() => {
  createWindow();
  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow();
  });
});

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit();
});
