"""Ambil screenshot full-page setiap halaman Sistem Klasifikasi Churn lewat Chrome headless (CDP)."""
import base64, json, os, subprocess, sys, time, urllib.request
import websocket

OUT = sys.argv[1]
SCRATCH = sys.argv[2] if len(sys.argv) > 2 else '/tmp'
BASE = 'http://127.0.0.1:8000'
CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
PORT = 9333
W, H, SCALE = 1440, 900, 1.5
os.makedirs(OUT, exist_ok=True)

proc = subprocess.Popen([CHROME, '--headless=new', f'--remote-debugging-port={PORT}', '--no-first-run',
                         '--no-default-browser-check', '--hide-scrollbars', f'--user-data-dir={SCRATCH}/chrome-prof',
                         f'--window-size={W},{H}', 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
for _ in range(50):
    try:
        urllib.request.urlopen(f'http://127.0.0.1:{PORT}/json/version', timeout=1); break
    except Exception:
        time.sleep(0.2)


class Tab:
    def __init__(self):
        t = json.loads(urllib.request.urlopen(urllib.request.Request(f'http://127.0.0.1:{PORT}/json/new?about:blank', method='PUT')).read())
        self.ws = websocket.create_connection(t['webSocketDebuggerUrl'], max_size=None)
        self.i = 0
        self.cmd('Page.enable')
        self.cmd('Emulation.setDeviceMetricsOverride', width=W, height=H, deviceScaleFactor=SCALE, mobile=False)

    def cmd(self, method, **params):
        self.i += 1
        my = self.i
        self.ws.send(json.dumps({'id': my, 'method': method, 'params': params}))
        while True:
            m = json.loads(self.ws.recv())
            if m.get('id') == my:
                if 'error' in m:
                    raise RuntimeError(m['error'])
                return m.get('result', {})

    def js(self, expr):
        return self.cmd('Runtime.evaluate', expression=expr, awaitPromise=True, returnByValue=True).get('result', {}).get('value')

    def wait_load(self):
        time.sleep(0.4)
        for _ in range(100):
            if self.js('document.readyState') == 'complete':
                break
            time.sleep(0.1)
        time.sleep(0.4)

    def go(self, path):
        self.cmd('Page.navigate', url=BASE + path)
        self.wait_load()

    def submit(self, js):
        self.js(js)
        self.wait_load()

    def shot(self, name):
        m = self.cmd('Page.getLayoutMetrics')
        h = int(m['cssContentSize']['height'])
        self.cmd('Emulation.setDeviceMetricsOverride', width=W, height=max(H, h), deviceScaleFactor=SCALE, mobile=False)
        time.sleep(0.3)
        data = self.cmd('Page.captureScreenshot', format='png', captureBeyondViewport=True)['data']
        self.cmd('Emulation.setDeviceMetricsOverride', width=W, height=H, deviceScaleFactor=SCALE, mobile=False)
        with open(os.path.join(OUT, name + '.png'), 'wb') as f:
            f.write(base64.b64decode(data))
        print('saved', name, f'{W}x{max(H, h)}')

    def login(self, email, pw):
        self.go('/login')
        self.submit(f"""document.querySelector('[name=email]').value={json.dumps(email)};
            document.querySelector('[name=password]').value={json.dumps(pw)};
            document.querySelector('form').submit();""")

    def logout(self):
        self.submit("document.querySelector('.sidebar-foot').submit()")


t = Tab()
t.cmd('Network.enable'); t.cmd('Network.clearBrowserCookies')

# --- Login (TC-01–TC-04)
t.go('/login'); t.shot('01_login')
t.submit("document.querySelector('form').submit()"); t.shot('02_login_isian_kosong_TC-04')
t.submit("document.querySelector('[name=email]').value='analis@churn.test';document.querySelector('[name=password]').value='salah';document.querySelector('form').submit()")
t.shot('03_login_password_salah_TC-03')

# --- Analis Data
t.login('analis@churn.test', 'rahasia123')
t.shot('04_analis_dashboard_TC-01')
t.go('/dataset'); t.shot('05_analis_dataset')
t.go('/preprocessing'); t.shot('06_analis_preprocessing')
t.go('/training'); t.shot('07_analis_training_evaluasi')
t.submit("document.querySelector('[name=n_estimators]').value='0';document.querySelector('form[action$=\"/training\"]').submit()")
t.shot('08_analis_training_hyperparameter_tidak_valid_TC-24')
t.go('/prediksi'); t.shot('09_analis_prediksi')
t.submit("""const s=document.getElementById('sample-picker');s.value='0';s.dispatchEvent(new Event('change'));
    document.querySelector('[name=age]').value='abc';document.querySelector('[name=vintage]').value='';
    document.querySelector('[name=dependents]').value='-1';document.getElementById('manual-form').submit();""")
t.shot('10_analis_prediksi_validasi_TC-32_33_35')
t.go('/prediksi?tab=batch'); t.shot('11_analis_prediksi_tab_csv_batch')
last = t.js("(document.querySelector('a[href*=\"/hasil-prediksi/\"]:not([href$=\"ekspor\"])')||{}).href")
if last:
    t.cmd('Page.navigate', url=last); t.wait_load(); t.shot('12_detail_prediksi')
t.go('/evaluasi'); t.shot('13_analis_buka_halaman_manajer_ditolak')
t.logout()

# --- Manajer Bank
t.login('manajer@churn.test', 'rahasia123')
t.shot('14_manajer_dashboard_TC-02')
t.go('/evaluasi'); t.shot('15_manajer_hasil_evaluasi_TC-29')
t.go('/hasil-prediksi'); t.shot('16_manajer_hasil_prediksi_ekspor_TC-40')
t.go('/preprocessing'); t.shot('17_manajer_akses_ditolak_TC-07')
t.logout()

t.go('/dashboard'); t.shot('18_tanpa_login_dialihkan_TC-06')
proc.terminate()
