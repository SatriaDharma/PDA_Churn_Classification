"""
Preprocessing dataset Bank Customer Churn (Kaggle, churn_prediction.csv).
https://www.kaggle.com/datasets/pentakrishnakishore/bank-customer-churn-data

Data dibagi 80:20 lebih dulu, lalu semua nilai yang dipelajari (pengisi missing
value, tanggal referensi, scaler) dihitung dari data latih saja. Data latih
disimpan dalam dua versi, tanpa SMOTE dan dengan SMOTE. Data uji tidak di-SMOTE.

Butuh: pip install pandas numpy scikit-learn
"""

import json
import pickle
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.model_selection import train_test_split
from sklearn.preprocessing import StandardScaler

RANDOM_STATE = 42
TEST_SIZE = 0.2
SMOTE_K_NEIGHBORS = 5

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "Dataset"
RAW_FILE = DATA_DIR / "churn_prediction.csv"

KOLOM_KATEGORIKAL = ["gender", "occupation"]
KOLOM_HAPUS = ["customer_id", "branch_code", "last_transaction"]


def fit_preprocessing(X_train_raw):
    """Hitung nilai pengisi dan tanggal referensi dari data latih."""
    last_trx = pd.to_datetime(X_train_raw["last_transaction"], errors="coerce")
    reference_date = last_trx.max()
    max_days = (reference_date - last_trx).dt.days.max()

    return {
        "fill_values": {
            "gender": "Unknown",
            "occupation": "Unknown",
            "dependents": float(X_train_raw["dependents"].median()),
            # city berisi kode kota, jadi pakai modus
            "city": float(X_train_raw["city"].mode()[0]),
        },
        "reference_date": reference_date.strftime("%Y-%m-%d"),
        "fill_days_no_transaction": int(max_days + 30),
    }


def transform_preprocessing(X_raw, params, feature_columns=None):
    """Isi missing value, buat fitur hari sejak transaksi terakhir, one hot, dan hapus kolom."""
    X = X_raw.copy()

    X = X.fillna(value=params["fill_values"])

    # "NaT" berarti nasabah tidak bertransaksi selama periode pengamatan
    last_trx = pd.to_datetime(X["last_transaction"], errors="coerce")
    reference_date = pd.Timestamp(params["reference_date"])
    X["days_since_last_transaction"] = (
        (reference_date - last_trx).dt.days.fillna(params["fill_days_no_transaction"])
    )

    X = pd.get_dummies(X, columns=KOLOM_KATEGORIKAL, drop_first=True, dtype=int)
    X = X.drop(columns=KOLOM_HAPUS)

    # Untuk data uji: samakan urutan kolom dengan data latih,
    # kategori yang tidak muncul diisi 0
    if feature_columns is not None:
        X = X.reindex(columns=feature_columns, fill_value=0)

    return X


def cari_k_tetangga(X_min, k, batch=1000):
    """Indeks k tetangga terdekat (Euclidean) untuk setiap baris X_min."""
    sq = (X_min ** 2).sum(axis=1)
    tetangga = np.empty((len(X_min), k), dtype=int)
    # dihitung per batch supaya matriks jaraknya tidak terlalu besar
    for awal in range(0, len(X_min), batch):
        blok = X_min[awal:awal + batch]
        jarak = sq[awal:awal + batch, None] + sq[None, :] - 2 * blok @ X_min.T
        idx = np.arange(len(blok))
        jarak[idx, awal + idx] = np.inf  # bukan tetangga dirinya sendiri
        tetangga[awal:awal + batch] = np.argsort(jarak, axis=1)[:, :k]
    return tetangga


def smote_manual(X, y, k=SMOTE_K_NEIGHBORS, random_state=RANDOM_STATE, kolom_biner=()):
    """SMOTE (Chawla dkk., 2002) sampai jumlah kelas minoritas sama dengan mayoritas.

    Data baru dibuat di antara satu data minoritas acak dan salah satu dari k
    tetangga terdekatnya: x_baru = x + gap * (x_nn - x), dengan gap acak 0 sampai 1.
    """
    rng = np.random.default_rng(random_state)
    kelas, jumlah = np.unique(y, return_counts=True)
    kelas_min = kelas[np.argmin(jumlah)]
    n_baru = jumlah.max() - jumlah.min()

    X_min = X[y == kelas_min].to_numpy(dtype=float)
    tetangga = cari_k_tetangga(X_min, k)

    asal = rng.integers(0, len(X_min), size=n_baru)
    pilih_nn = tetangga[asal, rng.integers(0, k, size=n_baru)]
    gap = rng.random((n_baru, 1))
    X_sintetis = X_min[asal] + gap * (X_min[pilih_nn] - X_min[asal])

    X_sintetis = pd.DataFrame(X_sintetis, columns=X.columns)
    # kolom dummy dibulatkan lagi supaya tetap 0 atau 1
    for kol in kolom_biner:
        X_sintetis[kol] = X_sintetis[kol].round().astype(int)

    X_res = pd.concat([X.reset_index(drop=True), X_sintetis], ignore_index=True)
    y_res = pd.concat(
        [y.reset_index(drop=True), pd.Series([kelas_min] * n_baru, name=y.name)],
        ignore_index=True,
    )
    return X_res, y_res


def terapkan_smote(X_train, y_train, gunakan_smote, kolom_biner=()):
    print("\nDistribusi kelas data latih sebelum SMOTE:")
    print(y_train.value_counts())

    if not gunakan_smote:
        return X_train, y_train

    X_res, y_res = smote_manual(X_train, y_train, kolom_biner=kolom_biner)

    print("\nDistribusi kelas data latih setelah SMOTE:")
    print(y_res.value_counts())
    return X_res, y_res


# Load data dan cek singkat

df = pd.read_csv(RAW_FILE)
print("Jumlah baris dan kolom awal:", df.shape)

print("\nDistribusi kelas churn (%):")
print(df["churn"].value_counts(normalize=True) * 100)

print("\nJumlah missing value per kolom:")
print(df.isnull().sum()[df.isnull().sum() > 0])
print("Jumlah last_transaction bernilai NaT:", (df["last_transaction"] == "NaT").sum())

print("\nJumlah baris duplikat:", df.duplicated().sum())


# Bagi data latih dan data uji

X_raw = df.drop(columns=["churn"])
y = df["churn"]

X_train_raw, X_test_raw, y_train, y_test = train_test_split(
    X_raw, y, test_size=TEST_SIZE, stratify=y, random_state=RANDOM_STATE
)
print("\nJumlah data latih:", len(X_train_raw))
print("Jumlah data uji:", len(X_test_raw))


# Missing value, rekayasa fitur, encoding, dan hapus kolom

params = fit_preprocessing(X_train_raw)
X_train = transform_preprocessing(X_train_raw, params)
feature_columns = list(X_train.columns)
X_test = transform_preprocessing(X_test_raw, params, feature_columns)

print("\nNilai pengisi dari data latih:", params["fill_values"])
print("Tanggal referensi:", params["reference_date"])
print("Sisa missing value data latih:", int(X_train.isnull().sum().sum()))
print("Sisa missing value data uji  :", int(X_test.isnull().sum().sum()))


# Standarisasi (kolom dummy tidak ikut, supaya tetap 0/1)

kolom_dummy = [c for c in feature_columns if c.startswith(tuple(f"{k}_" for k in KOLOM_KATEGORIKAL))]
numeric_cols = [c for c in feature_columns if c not in kolom_dummy]

scaler = StandardScaler()
X_train[numeric_cols] = scaler.fit_transform(X_train[numeric_cols])
X_test[numeric_cols] = scaler.transform(X_test[numeric_cols])


# Versi data latih dengan SMOTE untuk S2 dan S4

X_train_smote, y_train_smote = terapkan_smote(
    X_train, y_train, gunakan_smote=True, kolom_biner=kolom_dummy
)


# Simpan hasil

X_train.to_csv(DATA_DIR / "X_train_processed.csv", index=False)
y_train.to_csv(DATA_DIR / "y_train_processed.csv", index=False)
X_train_smote.to_csv(DATA_DIR / "X_train_smote.csv", index=False)
y_train_smote.to_csv(DATA_DIR / "y_train_smote.csv", index=False)
X_test.to_csv(DATA_DIR / "X_test_processed.csv", index=False)
y_test.to_csv(DATA_DIR / "y_test_processed.csv", index=False)

# scaler dan parameter ini dipakai lagi saat memprediksi data nasabah baru
with open(DATA_DIR / "scaler.pkl", "wb") as f:
    pickle.dump(scaler, f)
params["feature_columns"] = feature_columns
params["numeric_cols"] = numeric_cols
with open(DATA_DIR / "preprocessing_params.json", "w", encoding="utf-8") as f:
    json.dump(params, f, indent=2, ensure_ascii=False)

print("\nPreprocessing selesai. Berkas tersimpan di folder Dataset:")
print("  X/y_train_processed.csv : data latih tanpa SMOTE (S1, S3)")
print("  X/y_train_smote.csv     : data latih dengan SMOTE (S2, S4)")
print("  X/y_test_processed.csv  : data uji, dipakai keempat skenario")
print("  scaler.pkl, preprocessing_params.json : artefak preprocessing")
