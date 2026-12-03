"""Membaca dan memvalidasi dataset churn yang dikirim Laravel."""

import pandas as pd

from .ml.konfigurasi import KOLOM_DATASET


class DataError(Exception):
    pass


def baca_dataset(path) -> pd.DataFrame:
    df = pd.read_csv(path, parse_dates=['last_transaction'])
    return df


def validasi_dataset(path, min_baris: int, min_churn: int) -> dict:
    try:
        kolom = list(pd.read_csv(path, nrows=0).columns)
    except Exception as e:  # noqa: BLE001
        raise DataError(f'File dataset tidak dapat dibaca: {e}')
    kurang = [c for c in KOLOM_DATASET if c not in kolom]
    if kurang:
        raise DataError('Kolom tidak lengkap: ' + ', '.join(kurang) + '.')
    try:
        df = baca_dataset(path)
    except Exception as e:  # noqa: BLE001
        raise DataError(f'File dataset tidak dapat dibaca: {e}')
    if not set(df['churn'].dropna().unique()) <= {0, 1} or df['churn'].isna().any():
        raise DataError('Kolom churn harus berisi 0 atau 1 pada setiap baris.')
    n1 = int((df['churn'] == 1).sum())
    n0 = int((df['churn'] == 0).sum())
    if len(df) < min_baris or min(n0, n1) < min_churn:
        raise DataError(f'Data terlalu sedikit untuk pelatihan: minimal {min_baris} baris dengan masing-masing '
                        f'kelas paling sedikit {min_churn} baris (ditemukan {n0} tidak churn dan {n1} churn).')
    return {'rows': int(len(df)), 'columns': int(df.shape[1]), 'churn': n1, 'non_churn': n0}
