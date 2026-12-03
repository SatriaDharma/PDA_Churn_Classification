# ml_service — layanan ML Klasifikasi Churn (FastAPI)

Lihat `../README.md` untuk alur integrasi lengkap.

```bash
python -m venv .venv && source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env            # isi ML_API_KEY
uvicorn app.main:app --host 127.0.0.1 --port 8001
```

- `app/ml/` — kode ML manual (split, preprocessing, SMOTE, LR, RF, metrik, tuning, seleksi, pelatihan, inferensi). Sumber tunggal untuk notebook dan API.
- `app/main.py` — endpoint; `app/jobs.py` — pelatihan di proses terpisah; `app/preprocess_service.py` — preprocessing 7 tahap.
- `tools/build_notebook.py` — membangun `../notebook/Notebook_Klasifikasi_Churn.ipynb` dari kode `app/ml/`.
- `tests/` — `pip install -r requirements-dev.txt && pytest`.
