import os
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent


def _muat_env():
    berkas = BASE_DIR / '.env'
    if not berkas.is_file():
        return
    for baris in berkas.read_text(encoding='utf-8').splitlines():
        baris = baris.strip()
        if not baris or baris.startswith('#') or '=' not in baris:
            continue
        k, v = baris.split('=', 1)
        os.environ.setdefault(k.strip(), v.strip().strip('"').strip("'"))


_muat_env()

STORAGE_DIR = Path(os.getenv('ML_STORAGE_DIR', str(BASE_DIR / 'storage'))).resolve()
API_KEY = os.getenv('ML_API_KEY', '')
MAKS_BARIS_PREDIKSI = int(os.getenv('ML_MAX_PREDICT_ROWS', '10000'))
MIN_BARIS_DATASET = 200
MIN_CHURN_DATASET = 50

for sub in ('datasets', 'runs', 'jobs'):
    (STORAGE_DIR / sub).mkdir(parents=True, exist_ok=True)
