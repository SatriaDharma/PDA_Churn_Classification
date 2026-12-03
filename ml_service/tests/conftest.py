import os
import sys
import tempfile
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(RAIZ))
os.environ['ML_STORAGE_DIR'] = tempfile.mkdtemp(prefix='ml_test_')
os.environ['ML_API_KEY'] = 'kunci-uji'
