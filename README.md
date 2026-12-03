# Sistem Klasifikasi Churn Nasabah Bank — Notebook, Layanan ML (FastAPI), dan Aplikasi Web (Laravel)

Tiga folder terpisah yang memakai **satu kode pemodelan yang sama**:

```
PDA_Churn_Classification/
├── notebook/        Notebook_Klasifikasi_Churn.ipynb + churn_prediction.csv  (untuk dikumpulkan ke dosen)
├── ml_service/      Kode .py modular dibungkus FastAPI (preprocessing, SMOTE, LR, RF, tuning, seleksi model)
└── laravel/         Aplikasi web (login, dataset, preprocessing, training, evaluasi, prediksi)
```

Laravel **tidak** menghitung apa pun. Seluruh perhitungan ML dikerjakan `ml_service`; Laravel hanya mengirim dataset,
meminta proses, memantau status, dan menyimpan hasilnya ke MySQL untuk ditampilkan.

---------------------------------------------------------------------------------------------------

## 1. Alur integrasi

```
 Browser ──► Laravel ───────────────────────────────────────► FastAPI (ml_service)      penyimpanan ml_service/storage
              │                                                  │
 [Dataset]    │ unggah CSV → customer_records (MySQL)            │
 [Preprocessing]  1) ekspor customer_records → CSV sementara      │
              │   2) PUT  /datasets/ds{id}   ───────────────────►│ validasi 21 kolom, churn 0/1        datasets/ds{id}.csv
              │   3) POST /preprocess        ───────────────────►│ split 80:20, fit ChurnPrep, hitung   runs/<artifact_id>/
              │      ◄─ artifact_id + hasil 7 tahap ─────────────│ SMOTE untuk laporan tahap 7
              │   4) simpan ke preprocessing_runs                │
 [Model Training] 5) form hyperparameter → TrainingParams        │
              │   6) POST /train {artifact_id, params} ─────────►│ job baru (proses terpisah)           jobs/<job_id>/status.json
              │      ◄─ 202 {job_id} ────────────────────────────│ tuning 4 skenario (random search,
              │   7) browser polling GET /training/status (3 dtk)│   CV 5 lipatan, F1 churn) →
              │      Laravel → GET /jobs/{job_id} ──────────────►│   model akhir → seleksi model        S1..S4.pkl, result.json
              │   8) status finished → GET /jobs/{job_id}/result │
              │      → ml_models (4), evaluations (4), training_jobs
 [Prediksi]   │   9) POST /predict {job_id, scenario, rows} ────►│ ChurnPrep.transform + model.predict_proba
              │      ◄─ probability, label, derived ─────────────│
```

| Langkah di Laravel | Kelas / berkas | Endpoint FastAPI |
|---|---|---|
| Cek layanan (lencana "terhubung") | `MlServiceClient::isOnline()` | `GET /health` |
| Kirim dataset | `PreprocessingService::run()` → `MlServiceClient::uploadDataset()` | `PUT /datasets/{id}` |
| Preprocessing 7 tahap | `PreprocessingService::run()` → `preprocess()` | `POST /preprocess` |
| Mulai tuning + pelatihan | `TrainingService::start()` | `POST /train` (202; 409 jika masih ada job berjalan) |
| Pantau status | `TrainingController::status()` → `TrainingService::refresh()` | `GET /jobs/{job_id}` |
| Impor hasil | `TrainingService::import()` | `GET /jobs/{job_id}/result` |
| Batalkan | `TrainingService::cancel()` | `POST /jobs/{job_id}/cancel` |
| Prediksi form / CSV batch | `FastApiPredictor` (terikat ke `ChurnPredictor`) | `POST /predict` |

Semua endpoint selain `/health` memakai header `X-API-Key` (nilai `ML_SERVICE_KEY` di Laravel = `ML_API_KEY` di ml_service).

---------------------------------------------------------------------------------------------------

## 2. Menjalankan

### 2.1 Prasyarat
- Python 3.11 atau lebih baru (diuji di 3.13), pip.
- PHP 8.4 (sesuai `laravel/composer.lock`; Symfony 8 membutuhkan PHP ≥ 8.4.1), Composer, MySQL/MariaDB.

### 2.2 Layanan ML (FastAPI) — port 8001

```bash
cd ml_service
python -m venv .venv
source .venv/bin/activate            # Windows: .venv\Scripts\activate
pip install -r requirements.txt
cp .env.example .env                 # lalu ganti ML_API_KEY dengan kunci rahasia Anda
uvicorn app.main:app --host 127.0.0.1 --port 8001
```

Cek: buka `http://127.0.0.1:8001/health` → `{"status":"ok",...}`. Dokumentasi API otomatis ada di `http://127.0.0.1:8001/docs`.
Jangan memakai `--reload` saat pelatihan berjalan: memulai ulang server menghentikan proses pelatihan (statusnya akan ditandai gagal).
Folder `ml_service/storage/` dibuat otomatis (dataset, artefak preprocessing, model `.pkl`); lokasinya bisa diganti lewat `ML_STORAGE_DIR`.

### 2.3 Aplikasi web (Laravel) — port 8000

```bash
cd laravel
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```
DB_CONNECTION=mysql
DB_DATABASE=churn_app          # buat database kosong ini lebih dulu
DB_USERNAME=root
DB_PASSWORD=

ML_SERVICE_URL=http://127.0.0.1:8001
ML_SERVICE_KEY=<sama persis dengan ML_API_KEY di ml_service/.env>
```

```bash
php artisan migrate --seed           # membuat tabel + 2 akun uji
php artisan serve                    # http://127.0.0.1:8000
```

Akun uji (kata sandi `rahasia123`): `analis@churn.test` (Analis Data) dan `manajer@churn.test` (Manajer Bank).
Jika database sudah berisi data dari versi sebelumnya (yang memuat hasil notebook bawaan), gunakan `php artisan migrate:fresh --seed` agar model lama tidak tercampur.

### 2.4 Urutan pemakaian
1. Login **analis** → **Dataset**: unggah `churn_prediction.csv` lalu pilih sebagai dataset aktif.
2. **Preprocessing** → *Jalankan Preprocessing*. Tujuh tahap berjalan otomatis (±1 detik untuk 28 ribu baris); hasil tiap tahap ditampilkan.
3. **Model Training** → atur ruang pencarian hyperparameter (nilai awal = notebook) → *Mulai Tuning & Latih Model*. Halaman menampilkan status nyata (skenario, kandidat ke-n, lama berjalan) dan dapat dibatalkan. Setelah selesai, halaman otomatis memuat tabel perbandingan S1–S4 dan model terbaik.
4. **Prediksi Churn & Hasil**: input manual atau unggah CSV; memakai model terbaik.
5. Login **manajer** → **Hasil Evaluasi & Perbandingan** dan **Hasil Prediksi & Ekspor**.

---------------------------------------------------------------------------------------------------

## 3. Perubahan sesuai revisi

| Revisi | Penerapan |
|---|---|
| 1. UI lebih berwarna & responsif | `laravel/public/css/app.css` ditulis ulang: palet indigo/teal/rose, sidebar gelap, kartu & badge berwarna, grafik berwarna. Breakpoint 1180 / 900 / 640 / 420 px; di ≤ 900 px sidebar menjadi menu geser dengan tombol ☰; tabel bisa digeser horizontal; formulir satu kolom di ponsel. |
| 2. Preprocessing tanpa centang & tanpa persentase | Halaman hanya berisi tujuh tahap tetap (sesuai PPT), satu tombol, dan hasil nyata dari layanan Python. Tidak ada progress bar palsu; lama proses yang ditampilkan adalah waktu sungguhan. |
| 3. Training: hanya input ruang pencarian | Tidak ada pilihan skenario maupun algoritma; S1–S4 selalu dilatih. Isian = parameter random search (lihat bagian 4). Kode `.py` menerima isian itu secara dinamis (`ruang_pencarian()` di `app/ml/tuning.py`). |
| 4–5. Prediksi & lainnya | Prediksi tetap sama dari sisi pengguna; mesinnya kini `FastApiPredictor`. Evaluasi, dashboard, dan hasil prediksi memakai data hasil pelatihan sistem (bukan angka bawaan). |

---------------------------------------------------------------------------------------------------

## 4. Isian halaman Model Training ↔ kode Python ↔ notebook

| Isian di halaman | Payload `POST /train` → `params` | Dipakai di | Nilai awal (= notebook) |
|---|---|---|---|
| Jumlah kandidat (`n_iter`) | `n_iter` | `latih_semua(n_iter=…)` | 20 |
| C minimum / maksimum | `lr.c_min`, `lr.c_max` | C diambil acak skala log10 di antara keduanya | 0.001 / 100 |
| max_iter (LR) | `lr.max_iter` | `LogisticRegressionManual(max_iter=…)` | 100 |
| n_estimators (daftar) | `rf.n_estimators` | dipilih acak dari daftar | 50, 100, 150 |
| max_depth (daftar, `None` boleh) | `rf.max_depth` | dipilih acak dari daftar | None, 10, 15, 20, 30 |
| min_samples_leaf min / maks | `rf.min_samples_leaf_min/_max` | bilangan bulat acak di antara keduanya | 3 / 20 |
| max_features (daftar) | `rf.max_features` | `sqrt`, `log2`, atau pecahan | sqrt, log2, 0.3 |

`TrainingParams::fromRequest()` (Laravel) memvalidasi isian, lalu `app/schemas.py::TrainParams` (FastAPI) memvalidasi ulang; keduanya
menghasilkan struktur yang sama dengan `RUANG_PENCARIAN` di `app/ml/konfigurasi.py` dan di sel konfigurasi notebook.

Bagian yang **tetap** (tidak dapat diubah dari UI): dataset, algoritma LR + RF, random search dengan CV 5 lipatan stratified, metrik penentu F1 kelas churn,
SMOTE k = 5 rasio 1:1 hanya pada data latih (S2 dan S4), ambang 0,5, `random_state` 42, kriteria Gini, preprocessing 23 fitur.

### Pemilihan model terbaik (dilakukan di `app/ml/selection.py`, sama dengan sel 13 notebook)
1. Layak jika **ROC-AUC CV > 0,5** dan **F1 CV > F1 pembanding** `2p/(1+p)` (`p` = proporsi churn data latih).
2. Dari model layak, yang F1 CV-nya berada dalam **1 standard error** (std/√5) dari yang tertinggi dinyatakan *setara*.
3. Dari yang setara: **recall CV** tertinggi (3 desimal) → **ROC-AUC CV** → skenario lebih sederhana (urutan S1…S4).
Data uji hanya dipakai untuk pelaporan akhir, bukan untuk memilih model.

---------------------------------------------------------------------------------------------------

## 5. Menjaga notebook, `.py`, dan sistem tetap konsisten

- Teknis ML hanya ada di **satu tempat**: `ml_service/app/ml/*.py` (manual, hanya numpy/pandas).
- Notebook **dibangun dari modul itu**: `ml_service/tools/build_notebook.py` menyalin sumber fungsi/kelas (`inspect.getsource`) ke sel notebook.
  Jika Anda mengubah kode di `app/ml/`, bangun ulang notebook:
  ```bash
  cd ml_service
  pip install -r requirements-dev.txt
  python tools/build_notebook.py          # menulis ../notebook/Notebook_Klasifikasi_Churn.ipynb
  ```
- Tes `ml_service/tests/test_paritas_notebook.py` menjalankan notebook versi kecil dan membandingkan metrik uji, hyperparameter terbaik, dan model terpilih
  dengan hasil `latih_semua()` yang dipakai API. Jalankan semua tes: `pytest` (di folder `ml_service`, setelah `pip install -r requirements-dev.txt`).
- Menjalankan notebook penuh (default: 20 kandidat, pohon 50/100/150) memakan waktu lama; jalankan di Jupyter pada folder `notebook/`
  (`pip install -r requirements.txt`, lalu *Run All*). Hasilnya (`notebook/model_churn/`) tidak dipakai oleh sistem web; sistem melatih ulang lewat FastAPI.

---------------------------------------------------------------------------------------------------

## 6. Data yang tersimpan

**MySQL (Laravel)** — tabel lama tetap; tambahan dari migrasi `2026_12_03_000008`:
- `preprocessing_runs.artifact_id` → ID artefak di layanan ML; `stage_results` menyimpan hasil 7 tahap.
- `training_jobs` → satu baris per pelatihan: `job_id`, `params` (ruang pencarian yang diinput), `status`, `progress`, `selection` (baseline F1, batas setara, model aktif).
- `ml_models` → 4 baris per pelatihan (S1–S4): `job_id`, `hyperparameters` terbaik, `eligibility`, `is_equivalent`, `cv_scores`, `is_best`.
- `evaluations` → metrik data uji, confusion matrix, kurva ROC, F1 latih, koefisien / feature importance.

**ml_service/storage** — `datasets/` (CSV kiriman Laravel), `runs/<artifact_id>/` (dataset, indeks split, `ChurnPrep` ter-fit), `jobs/<job_id>/` (`status.json`, `result.json`, `S1–S4.pkl`).
File `.pkl` dibuat dan dibaca hanya oleh layanan ini; jangan menaruh file `.pkl` dari sumber lain di folder tersebut.

---------------------------------------------------------------------------------------------------

## 7. Catatan waktu & operasional

- Preprocessing data penuh (28.382 baris): ±0,3 detik (terukur). Karena itu tidak ada progress bar.
- Tuning: 4 skenario × `n_iter` × 5 lipatan = 400 pelatihan model pada `n_iter` 20. Logistic Regression cepat; Random Forest dominan memakan waktu
  (bergantung jumlah pohon dan kedalaman). Waktu penuh pada data lengkap belum diukur di sini; gunakan `n_iter` kecil (mis. 3) dan pohon 10–20 untuk mencoba alur lebih dulu.
- Satu pelatihan pada satu waktu: memulai job kedua dijawab 409 "masih ada pelatihan yang berjalan" (tombol dinonaktifkan di UI).
- Jika layanan ML dimatikan saat pelatihan, job ditandai **gagal** dan harus dimulai ulang. Model terbaik dari pelatihan sebelumnya tetap dipakai untuk prediksi.
- Prediksi batch dikirim per 2.000 baris; batas Laravel 5.000 baris per unggahan, batas layanan 10.000 baris per permintaan (`ML_MAX_PREDICT_ROWS`).
- Saat produksi: jalankan uvicorn lewat supervisor/systemd, bind ke `127.0.0.1`, jangan buka port 8001 ke luar, dan ganti `ML_API_KEY`.
  Jika memakai Nginx/Apache untuk Laravel, naikkan timeout PHP bila dataset sangat besar (`PreprocessingController` sudah memanggil `set_time_limit(0)`).

## 8. Pemecahan masalah

| Gejala | Penyebab / solusi |
|---|---|
| Lencana "Layanan ML: tidak terhubung" | uvicorn belum jalan atau `ML_SERVICE_URL` salah. Jalankan perintah di 2.2, cek `/health`. |
| "Layanan ML menolak kunci akses" | `ML_SERVICE_KEY` (Laravel) ≠ `ML_API_KEY` (ml_service). Samakan, lalu `php artisan config:clear` dan restart uvicorn. |
| "Kolom tidak lengkap" saat preprocessing | Dataset di database tidak memiliki 21 kolom asli; unggah ulang `churn_prediction.csv`. |
| "Masih ada pelatihan yang berjalan" | Tunggu selesai atau tekan *Batalkan pelatihan*. |
| Status pelatihan "Gagal: … berhenti sebelum selesai" | Layanan ML dimulai ulang (mis. `--reload`) saat pelatihan. Mulai ulang pelatihan. |
| "Model tidak ditemukan di layanan ML" saat prediksi | Folder `ml_service/storage/jobs` dihapus/diganti. Latih ulang. |
| Prediksi: "Model belum tersedia" | Belum ada pelatihan selesai dengan minimal satu skenario *Layak*. |
| `composer install` gagal di PHP 8.3 | `composer.lock` memerlukan PHP ≥ 8.4.1. Perbarui PHP, atau hapus `composer.lock` lalu `composer update`. |

> `laravel/CLAUDE.md` dan `AGENTS.md` bawaan repositori tidak diubah dan tidak berpengaruh pada aplikasi.
