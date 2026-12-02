"""
Preprocessing data nasabah baru sebelum diprediksi.

Langkahnya sama dengan transform_preprocessing() di ml/preprocessing_churn.py,
dan memakai nilai yang disimpan saat pelatihan (preprocessing_params.json dan
scaler.pkl), sehingga data baru diolah persis seperti data uji.
"""

import pandas as pd

KOLOM_KATEGORIKAL = ["gender", "occupation"]
KOLOM_HAPUS = ["customer_id", "branch_code", "last_transaction"]


def transform(rows, params, scaler):
    """Ubah baris mentah menjadi (fitur belum distandarisasi, fitur siap model)."""
    X = pd.DataFrame(rows)
    for kol in KOLOM_HAPUS:
        if kol not in X.columns:
            X[kol] = None

    # imputasi dengan nilai dari data latih
    X = X.fillna(value=params["fill_values"])

    # tanggal kosong = tidak bertransaksi selama periode pengamatan
    last_trx = pd.to_datetime(X["last_transaction"], errors="coerce")
    X["days_since_last_transaction"] = (
        (pd.Timestamp(params["reference_date"]) - last_trx).dt.days.fillna(params["fill_days_no_transaction"])
    )

    # Tanpa drop_first: pada data baru yang hanya berisi satu atau dua baris,
    # drop_first akan membuang kategori yang kebetulan muncul pertama (misalnya
    # gender_Male), bukan kategori acuan saat pelatihan. Kolom acuan (gender_Female,
    # occupation_Unknown) terbuang sendiri oleh reindex di bawah.
    X = pd.get_dummies(X, columns=KOLOM_KATEGORIKAL, dtype=int)
    X = X.drop(columns=KOLOM_HAPUS)

    # kolom disamakan dengan data latih; kategori yang tidak dikenal menjadi 0 semua
    X = X.reindex(columns=params["feature_columns"], fill_value=0).astype(float)

    X_scaled = X.copy()
    numeric_cols = params["numeric_cols"]
    X_scaled[numeric_cols] = scaler.transform(X[numeric_cols])
    return X, X_scaled
