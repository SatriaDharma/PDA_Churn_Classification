"""
Cek bahwa API memberi hasil yang sama dengan notebook.

1. Data uji mentah dibentuk ulang dengan split yang sama (80:20, stratify, random_state=42).
2. Hasil preprocessing API dibandingkan dengan X_test_processed.csv.
3. Data uji diprediksi lewat endpoint /predict, lalu metriknya dibandingkan
   dengan model_terbaik.json.
4. Prediksi satu per satu harus sama dengan prediksi sekaligus.

Menjalankan (dari folder root repo):
    python -m api.cek_konsistensi
"""

import json
import math

import numpy as np
import pandas as pd
from fastapi.testclient import TestClient
from sklearn.metrics import accuracy_score, f1_score, precision_score, recall_score, roc_auc_score
from sklearn.model_selection import train_test_split

from .main import DATA_DIR, INFO, PARAMS, SCALER, app
from .preprocessing import transform

df = pd.read_csv(DATA_DIR / "churn_prediction.csv")
X_raw, y = df.drop(columns=["churn"]), df["churn"]
_, X_test_raw, _, y_test = train_test_split(X_raw, y, test_size=0.2, stratify=y, random_state=42)

# 2. preprocessing
_, X_api = transform(X_test_raw.to_dict(orient="records"), PARAMS, SCALER)
X_nb = pd.read_csv(DATA_DIR / "X_test_processed.csv")
selisih = float(np.abs(X_api.to_numpy() - X_nb.to_numpy()).max())
print(f"Selisih maksimum preprocessing API vs X_test_processed.csv: {selisih:.2e}")
assert selisih < 1e-9

# 3. endpoint /predict pada seluruh data uji
client = TestClient(app)


def bersihkan(rec):
    rec = {k: (None if isinstance(v, float) and math.isnan(v) else v) for k, v in rec.items()}
    if rec.get("last_transaction") in ("NaT", ""):
        rec["last_transaction"] = None
    return rec


rows = [bersihkan(r) for r in X_test_raw.to_dict(orient="records")]
hasil = []
for awal in range(0, len(rows), 2500):  # batas API 5000 baris per permintaan
    res = client.post("/predict", json={"rows": rows[awal:awal + 2500]})
    assert res.status_code == 200, res.text[:500]
    hasil += res.json()["results"]
proba = np.array([h["probability"] for h in hasil])
label = np.array([h["label"] for h in hasil])

metrik = {
    "accuracy": accuracy_score(y_test, label),
    "precision": precision_score(y_test, label),
    "recall": recall_score(y_test, label),
    "f1": f1_score(y_test, label),
    "roc_auc": roc_auc_score(y_test, proba),
}
print("\nMetrik      API     model_terbaik.json")
for k, v in metrik.items():
    acuan = INFO["metrik_data_uji"][k]
    print(f"{k:<10} {v:.3f}   {acuan:.3f}")
    assert round(v, 3) == acuan

# 4. satu per satu vs sekaligus (20 baris pertama)
for i in range(20):
    satu = client.post("/predict", json={"rows": [rows[i]]}).json()["results"][0]
    assert satu["probability"] == hasil[i]["probability"], i

print("\nSemua cek lolos: API konsisten dengan notebook.")
print(json.dumps(client.get("/health").json()))
