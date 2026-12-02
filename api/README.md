# API Model Churn (FastAPI)

Layanan ini memuat model terbaik **S4 (Random Forest + SMOTE)** dari `ml/Dataset/hasil/model_terbaik.pkl`,
beserta `ml/Dataset/scaler.pkl` dan `ml/Dataset/preprocessing_params.json`. Laravel memanggil layanan ini
untuk menu **Prediksi Churn** (form manual dan upload CSV batch).

## Menjalankan

Dari folder root repo:

```bash
python -m venv .venv
source .venv/bin/activate        # Windows: .venv\Scripts\activate
pip install -r api/requirements.txt
uvicorn api.main:app --port 8001
```

Lalu jalankan Laravel seperti biasa (`composer serve` atau `php artisan serve`). Alamat API diatur di `.env`:

```
CHURN_PREDICTOR=fastapi
CHURN_API_URL=http://127.0.0.1:8001
```

Kalau Python tidak tersedia, isi `CHURN_PREDICTOR=php` supaya prediksi memakai `PhpForestPredictor`
(hasilnya sama persis).

## Endpoint

| Method | Path | Isi |
|---|---|---|
| GET | `/health` | Status layanan |
| GET | `/model` | Info model terbaik (isi `model_terbaik.json`) |
| POST | `/predict` | Prediksi 1–5.000 nasabah |
| GET | `/docs` | Dokumentasi interaktif (Swagger) |

Contoh `POST /predict`:

```json
{
  "rows": [
    {
      "customer_id": "1", "vintage": 2101, "age": 66, "gender": "Male", "dependents": 0,
      "occupation": "self_employed", "city": 187, "customer_nw_category": 2, "branch_code": "755",
      "current_balance": 1458.71, "previous_month_end_balance": 1458.71,
      "average_monthly_balance_prevQ": 1458.71, "average_monthly_balance_prevQ2": 1449.07,
      "current_month_credit": 0.2, "previous_month_credit": 0.2,
      "current_month_debit": 0.2, "previous_month_debit": 0.2,
      "current_month_balance": 1458.71, "previous_month_balance": 1458.71,
      "last_transaction": "2019-05-21"
    }
  ]
}
```

Jawaban berisi `probability` (peluang churn), `label` (1 = churn jika peluang ≥ 0,5), dan `derived`
(fitur setelah imputasi dan one-hot, sebelum standardisasi). `gender`, `dependents`, `occupation`, `city`,
dan `last_transaction` boleh kosong; nilainya diisi seperti saat pelatihan.

## Cek konsistensi dengan notebook

```bash
python -m api.cek_konsistensi
```

Skrip ini membentuk ulang data uji (split 80:20, `random_state=42`), membandingkan hasil preprocessing API
dengan `X_test_processed.csv`, lalu memastikan metrik prediksi API sama dengan `model_terbaik.json`
(accuracy 0,821; precision 0,513; recall 0,661; F1 0,577; ROC-AUC 0,831).
