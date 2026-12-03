"""Memastikan notebook dan modul layanan FastAPI menghasilkan angka yang sama.

Notebook uji (4.000 baris, 2 kandidat) dibangun dari kode modul yang sama, dijalankan,
lalu metrik data uji dan hyperparameter terbaiknya dibandingkan dengan latih_semua().
"""
import json
import os
import subprocess
import sys
from pathlib import Path

import pandas as pd
import pytest

pytest.importorskip('nbclient')
pytest.importorskip('ipykernel')

from app.ml.konfigurasi import RUANG_PENCARIAN, SEED, TEST_SIZE
from app.ml.split import stratified_split
from app.ml.training import latih_semua

RAIZ = Path(__file__).resolve().parents[1]
CSV = RAIZ.parent / 'notebook' / 'churn_prediction.csv'


def test_notebook_sama_dengan_layanan(tmp_path):
    nb = tmp_path / 'uji.ipynb'
    subprocess.run([sys.executable, str(RAIZ / 'tools' / 'build_notebook.py'), '--uji', '--keluar', str(nb)], check=True)
    (tmp_path / 'churn_prediction.csv').write_bytes(CSV.read_bytes())
    subprocess.run([sys.executable, '-m', 'nbconvert', '--to', 'notebook', '--execute', str(nb), '--output', 'hasil.ipynb',
                    '--ExecutePreprocessor.timeout=900'], cwd=tmp_path, check=True, capture_output=True)
    meta = json.loads((tmp_path / 'model_churn' / 'metadata.json').read_text())

    df = pd.read_csv(CSV, parse_dates=['last_transaction']).sample(4000, random_state=1).reset_index(drop=True)
    y = df['churn'].to_numpy()
    X = df.drop(columns='churn')
    tr, te = stratified_split(y, TEST_SIZE, SEED)
    ruang = {'lr': RUANG_PENCARIAN['lr'], 'rf': {**RUANG_PENCARIAN['rf'], 'n_estimators': [10, 20]}}
    hasil, _, _ = latih_semua(X.iloc[tr].reset_index(drop=True), y[tr], X.iloc[te].reset_index(drop=True), y[te], 2, ruang)

    assert meta['model_aktif'] == hasil['model_aktif']
    for sid, s in hasil['scenarios'].items():
        for k in ['accuracy', 'precision', 'recall', 'f1', 'roc_auc']:
            assert abs(meta[sid]['uji'][k] - s['test'][k]) < 1e-9, (sid, k)
        assert meta[sid]['hyperparameter'] == s['hyperparameters']
        assert meta[sid]['status'] == s['status']
