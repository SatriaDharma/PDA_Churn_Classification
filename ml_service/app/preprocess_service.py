import pickle
import shutil
import time
import uuid

import numpy as np

from .config import STORAGE_DIR
from .data import baca_dataset
from .ml.konfigurasi import SEED, TEST_SIZE
from .ml.preprocessing import ChurnPrep
from .ml.smote import smote
from .ml.split import stratified_split
from .ml.stages import laporan_tahap
from .storage import dir_run, path_dataset, tulis_json


def jalankan_preprocessing(dataset_id: str) -> dict:
    t0 = time.time()
    sumber = path_dataset(dataset_id)
    if not sumber.is_file():
        raise FileNotFoundError('Dataset belum dikirim ke layanan ML.')
    df = baca_dataset(sumber)
    y = df['churn'].to_numpy()
    X = df.drop(columns='churn')

    idx_latih, idx_uji = stratified_split(y, TEST_SIZE, SEED)
    X_latih = X.iloc[idx_latih].reset_index(drop=True)
    X_uji = X.iloc[idx_uji].reset_index(drop=True)
    y_latih, y_uji = y[idx_latih], y[idx_uji]

    prep = ChurnPrep().fit(X_latih)
    Xtr = prep.transform(X_latih)
    prep.transform(X_uji)
    _, y_smote = smote(Xtr, y_latih, k=5, ratio=1.0)
    laporan = laporan_tahap(df, y_latih, y_uji, prep, (int((y_smote == 0).sum()), int((y_smote == 1).sum())))

    artifact_id = uuid.uuid4().hex[:12]
    folder = dir_run(artifact_id)
    folder.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(sumber, folder / 'dataset.csv')
    np.savez(folder / 'split.npz', latih=idx_latih, uji=idx_uji)
    with open(folder / 'prep.pkl', 'wb') as f:
        pickle.dump(prep, f)

    hasil = {
        'artifact_id': artifact_id,
        'dataset_id': str(dataset_id),
        'reference_date': prep.ref_date.strftime('%Y-%m-%d'),
        'max_days': int(prep.fill_days - 30),
        'test_size': TEST_SIZE,
        'random_state': SEED,
        'median_values': {k: float(v) for k, v in prep.median.items()},
        'feature_columns': prep.cols,
        'numeric_columns': prep.num_cols,
        'scaler_path': f'runs/{artifact_id}/prep.pkl',
        'stage_results': laporan,
        'elapsed_seconds': round(time.time() - t0, 3),
    }
    tulis_json(folder / 'meta.json', hasil)
    return hasil


def muat_run(artifact_id: str):
    """Memuat data latih/uji mentah dari artefak preprocessing."""
    folder = dir_run(artifact_id)
    if not (folder / 'meta.json').is_file():
        raise FileNotFoundError('Artefak preprocessing tidak ditemukan. Jalankan preprocessing ulang.')
    df = baca_dataset(folder / 'dataset.csv')
    s = np.load(folder / 'split.npz')
    y = df['churn'].to_numpy()
    X = df.drop(columns='churn')
    il, iu = s['latih'], s['uji']
    return (X.iloc[il].reset_index(drop=True), y[il], X.iloc[iu].reset_index(drop=True), y[iu])
