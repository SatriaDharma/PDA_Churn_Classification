"""
Layanan FastAPI untuk model churn terbaik (S4: Random Forest + SMOTE).

Menjalankan (dari folder root repo):
    pip install -r api/requirements.txt
    uvicorn api.main:app --port 8001

Dokumentasi interaktif: http://127.0.0.1:8001/docs
"""

import json
import os
import pickle
from datetime import date
from pathlib import Path
from typing import Literal

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field

from .preprocessing import transform

ROOT = Path(__file__).resolve().parent.parent
DATA_DIR = Path(os.getenv("CHURN_DATA_DIR", ROOT / "ml" / "Dataset"))
MODEL_FILE = DATA_DIR / "hasil" / "model_terbaik.pkl"
MODEL_INFO_FILE = DATA_DIR / "hasil" / "model_terbaik.json"
SCALER_FILE = DATA_DIR / "scaler.pkl"
PARAMS_FILE = DATA_DIR / "preprocessing_params.json"

MAX_ROWS = 5000


def _load():
    with open(MODEL_FILE, "rb") as f:
        model = pickle.load(f)
    with open(SCALER_FILE, "rb") as f:
        scaler = pickle.load(f)
    with open(PARAMS_FILE, encoding="utf-8") as f:
        params = json.load(f)
    with open(MODEL_INFO_FILE, encoding="utf-8") as f:
        info = json.load(f)
    if list(model.feature_names_in_) != params["feature_columns"]:
        raise RuntimeError("Urutan fitur model tidak sama dengan preprocessing_params.json")
    return model, scaler, params, info


MODEL, SCALER, PARAMS, INFO = _load()
THRESHOLD = float(INFO.get("ambang", 0.5))

app = FastAPI(
    title="API Klasifikasi Churn Nasabah Bank",
    description="Prediksi churn dengan model terbaik " + INFO["skenario"] + " (" + INFO["algoritma"] + ").",
    version="1.0.0",
)


class Nasabah(BaseModel):
    """Satu baris data nasabah mentah, kolom sama dengan churn_prediction.csv (tanpa churn)."""

    customer_id: str | int | None = None
    vintage: float = Field(ge=0)
    age: float = Field(ge=0)
    gender: str | None = None
    dependents: float | None = Field(default=None, ge=0)
    occupation: str | None = None
    city: float | None = None
    customer_nw_category: float = Field(ge=1, le=3)
    branch_code: str | int | None = None
    current_balance: float
    previous_month_end_balance: float
    average_monthly_balance_prevQ: float
    average_monthly_balance_prevQ2: float
    current_month_credit: float
    previous_month_credit: float
    current_month_debit: float
    previous_month_debit: float
    current_month_balance: float
    previous_month_balance: float
    last_transaction: date | None = None

    model_config = {
        "json_schema_extra": {
            "example": {
                "customer_id": "1",
                "vintage": 2101,
                "age": 66,
                "gender": "Male",
                "dependents": 0,
                "occupation": "self_employed",
                "city": 187,
                "customer_nw_category": 2,
                "branch_code": "755",
                "current_balance": 1458.71,
                "previous_month_end_balance": 1458.71,
                "average_monthly_balance_prevQ": 1458.71,
                "average_monthly_balance_prevQ2": 1449.07,
                "current_month_credit": 0.2,
                "previous_month_credit": 0.2,
                "current_month_debit": 0.2,
                "previous_month_debit": 0.2,
                "current_month_balance": 1458.71,
                "previous_month_balance": 1458.71,
                "last_transaction": "2019-05-21",
            }
        }
    }


class PermintaanPrediksi(BaseModel):
    rows: list[Nasabah] = Field(min_length=1, max_length=MAX_ROWS)


class HasilPrediksi(BaseModel):
    probability: float
    label: Literal[0, 1]
    derived: dict[str, float]


class ResponsPrediksi(BaseModel):
    skenario: str
    algoritma: str
    threshold: float
    results: list[HasilPrediksi]


@app.get("/health")
def health():
    return {"status": "ok", "model_loaded": True, "skenario": INFO["skenario"]}


@app.get("/model")
def model_info():
    """Informasi model terbaik (isi model_terbaik.json)."""
    return INFO


@app.post("/predict", response_model=ResponsPrediksi)
def predict(req: PermintaanPrediksi):
    rows = [r.model_dump() for r in req.rows]
    for r in rows:
        if r["last_transaction"] is not None:
            r["last_transaction"] = r["last_transaction"].isoformat()
    try:
        X_raw, X = transform(rows, PARAMS, SCALER)
    except Exception as e:  # data rusak yang lolos validasi
        raise HTTPException(status_code=422, detail=f"Preprocessing gagal: {e}") from e

    # sama dengan scikit-learn: peluang kelas 1, churn jika >= ambang
    proba = MODEL.predict_proba(X)[:, list(MODEL.classes_).index(1)]
    results = []
    for i, p in enumerate(proba):
        derived = {k: (int(v) if float(v).is_integer() else float(v)) for k, v in X_raw.iloc[i].items()}
        results.append({"probability": float(p), "label": int(p >= THRESHOLD), "derived": derived})

    return {
        "skenario": INFO["skenario"],
        "algoritma": INFO["algoritma"],
        "threshold": THRESHOLD,
        "results": results,
    }
