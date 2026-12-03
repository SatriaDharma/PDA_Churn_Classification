import numpy as np
import pandas as pd

from .konfigurasi import INPUT_MENTAH


def siapkan_baris(rows):
    df = pd.DataFrame([{k: r.get(k) for k in INPUT_MENTAH} for r in rows], columns=INPUT_MENTAH)
    df['last_transaction'] = pd.to_datetime(df['last_transaction'], errors='coerce')
    for c in ['gender', 'occupation']:
        df[c] = df[c].astype(object).where(df[c].notna(), np.nan)
    return df


def prediksi(paket, rows):
    df = siapkan_baris(rows)
    prep, model = paket['prep'], paket['model']
    p = model.predict_proba(prep.transform(df))
    turunan = prep._fitur(df)
    hasil = []
    for i in range(len(df)):
        hasil.append({'probability': float(p[i]),
                      'label': int(p[i] >= paket['threshold']),
                      'derived': {k: float(v) for k, v in turunan.iloc[i].items()}})
    return hasil
