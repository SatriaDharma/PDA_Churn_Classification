"""Uji alur lengkap API: unggah dataset -> preprocessing -> pelatihan -> hasil -> prediksi."""
import io
import os
import time
from pathlib import Path

import numpy as np
import pandas as pd
import pytest
from fastapi.testclient import TestClient

from app.main import app
from app.ml.konfigurasi import KOLOM_DATASET

CSV = os.getenv('ML_TEST_CSV', str(Path(__file__).resolve().parents[2] / 'notebook' / 'churn_prediction.csv'))
H = {'X-API-Key': 'kunci-uji'}
PARAMS = {
    'n_iter': 2,
    'lr': {'c_min': 0.01, 'c_max': 10, 'max_iter': 100},
    'rf': {'n_estimators': [10, 20], 'max_depth': [None, 10], 'min_samples_leaf_min': 3,
           'min_samples_leaf_max': 10, 'max_features': ['sqrt', 'log2', 0.3]},
}


@pytest.fixture(scope='module')
def client():
    return TestClient(app)


@pytest.fixture(scope='module')
def csv_kecil(tmp_path_factory):
    df = pd.read_csv(CSV).sample(3000, random_state=1)
    p = tmp_path_factory.mktemp('d') / 'kecil.csv'
    df.to_csv(p, index=False)
    return p


def test_health_dan_kunci(client):
    assert client.get('/health').json()['status'] == 'ok'
    assert client.post('/preprocess', json={'dataset_id': '1'}).status_code == 401


def test_dataset_ditolak_jika_kolom_kurang(client):
    r = client.put('/datasets/rusak', headers=H, files={'file': ('x.csv', io.BytesIO(b'a,b\n1,2\n'), 'text/csv')})
    assert r.status_code == 422 and 'Kolom tidak lengkap' in r.json()['detail']


def test_alur_lengkap(client, csv_kecil):
    with open(csv_kecil, 'rb') as f:
        r = client.put('/datasets/7', headers=H, files={'file': ('kecil.csv', f, 'text/csv')})
    assert r.status_code == 200 and r.json()['rows'] == 3000

    r = client.post('/preprocess', headers=H, json={'dataset_id': '7'})
    assert r.status_code == 200
    prep = r.json()
    assert len(prep['feature_columns']) == 23 and len(prep['numeric_columns']) == 16
    assert set(prep['stage_results']['stages']) == {'1', '2', '3', '4', '5', '6', '7'}
    assert prep['stage_results']['split']['n_train'] + prep['stage_results']['split']['n_test'] == 3000
    ta = prep['stage_results']['train_after']
    assert ta['0'] == ta['1']

    r = client.post('/train', headers=H, json={'artifact_id': prep['artifact_id'], 'params': PARAMS})
    assert r.status_code == 202
    job_id = r.json()['job_id']
    assert client.post('/train', headers=H, json={'artifact_id': prep['artifact_id'], 'params': PARAMS}).status_code == 409

    for _ in range(300):
        s = client.get(f'/jobs/{job_id}', headers=H).json()
        if s['status'] != 'running':
            break
        time.sleep(1)
    assert s['status'] == 'finished', s
    assert s['progress']['done'] == s['progress']['total'] == 12

    hasil = client.get(f'/jobs/{job_id}/result', headers=H).json()
    assert set(hasil['scenarios']) == {'S1', 'S2', 'S3', 'S4'}
    assert hasil['params']['n_iter'] == 2
    assert sum(1 for v in hasil['scenarios'].values() if v['aktif']) == 1
    assert len(hasil['cv_results']['S3']) == 2

    row = pd.read_csv(csv_kecil).iloc[0].to_dict()
    row['last_transaction'] = None if pd.isna(row['last_transaction']) else row['last_transaction']
    row = {k: (None if isinstance(v, float) and np.isnan(v) else v) for k, v in row.items()}
    aktif = hasil['model_aktif']
    r = client.post('/predict', headers=H, json={'job_id': job_id, 'scenario': aktif, 'rows': [row, {**row, 'gender': None, 'city': None}]})
    assert r.status_code == 200
    out = r.json()['results']
    assert len(out) == 2 and 0 <= out[0]['probability'] <= 1
    assert out[0]['label'] == int(out[0]['probability'] >= 0.5)
    assert 'days_since_last_transaction' in out[0]['derived']


def test_validasi_parameter(client):
    bad = {**PARAMS, 'lr': {'c_min': 10, 'c_max': 1, 'max_iter': 100}}
    r = client.post('/train', headers=H, json={'artifact_id': 'zzz', 'params': bad})
    assert r.status_code == 422
    bad = {**PARAMS, 'rf': {**PARAMS['rf'], 'max_features': ['banyak']}}
    assert client.post('/train', headers=H, json={'artifact_id': 'zzz', 'params': bad}).status_code == 422
