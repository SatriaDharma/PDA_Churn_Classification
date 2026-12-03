"""Orkestrasi pelatihan empat skenario (urutan sama dengan notebook)."""

import time

import numpy as np

from .konfigurasi import K_FOLD, SEED, SKENARIO, NAMA, THRESHOLD
from .metrics import metrics, roc_curve
from .preprocessing import ChurnPrep
from .selection import pilih_model_terbaik
from .smote import smote
from .tuning import buat_model, random_search, ruang_pencarian, siapkan_lipatan


def titik_roc(y, p, maks=150):
    fpr, tpr = roc_curve(y, p)
    idx = np.unique(np.linspace(0, len(fpr) - 1, maks).astype(int))
    return [[round(float(fpr[i]), 5), round(float(tpr[i]), 5)] for i in idx]


def skor_fitur(algo, model, kolom):
    if algo == 'LR':
        skor = [{'feature': k, 'value': float(b), 'odds': float(np.exp(b))} for k, b in zip(kolom, model.coef_)]
        skor.sort(key=lambda s: -abs(s['value']))
    else:
        skor = [{'feature': k, 'value': float(v)} for k, v in zip(kolom, model.feature_importances_)]
        skor.sort(key=lambda s: -s['value'])
    return skor


def _angka(d):
    return {k: (float(v) if isinstance(v, (np.floating, float)) else int(v)) for k, v in d.items()}


def latih_semua(X_latih, y_latih, X_uji, y_uji, n_iter, ruang, lapor=None, tahap=None):
    """Mengembalikan (ringkasan JSON, paket model per skenario, tabel CV per skenario)."""
    tahap = tahap or (lambda teks: None)
    t_awal = time.time()

    tahap('Menyiapkan data latih, SMOTE, dan lipatan cross-validation')
    prep = ChurnPrep().fit(X_latih)
    Xtr, Xte = prep.transform(X_latih), prep.transform(X_uji)
    Xtr_smote, ytr_smote = smote(Xtr, y_latih, k=5, ratio=1.0)
    lipatan = {False: siapkan_lipatan(X_latih, y_latih, False),
               True: siapkan_lipatan(X_latih, y_latih, True)}
    kandidat = {'LR': ruang_pencarian('LR', n_iter, ruang), 'RF': ruang_pencarian('RF', n_iter, ruang)}

    cv_hasil, terbaik, waktu_tuning = {}, {}, {}
    for sid, (algo, pakai_smote) in SKENARIO.items():
        tahap(f'Tuning hyperparameter {sid} ({NAMA[sid]})')
        t0 = time.time()
        cv = random_search(sid, algo, lipatan[pakai_smote], kandidat[algo], lapor=lapor)
        waktu_tuning[sid] = time.time() - t0
        cv_hasil[sid] = cv
        i = int(cv['f1_mean'].idxmax())
        terbaik[sid] = {'index': i, 'params': kandidat[algo][i], 'cv': cv.loc[i]}

    model, paket = {}, {}
    waktu_final = {}
    for sid, (algo, pakai_smote) in SKENARIO.items():
        tahap(f'Melatih model akhir {sid}')
        t0 = time.time()
        A, ya = (Xtr_smote, ytr_smote) if pakai_smote else (Xtr, y_latih)
        model[sid] = buat_model(algo, terbaik[sid]['params']).fit(A, ya)
        waktu_final[sid] = time.time() - t0
        paket[sid] = {'prep': prep, 'model': model[sid], 'threshold': THRESHOLD, 'scenario': sid}
        if lapor:
            lapor(sid, None, None, None, waktu_final[sid])

    tahap('Evaluasi pada data uji dan pemilihan model terbaik')
    seleksi = pilih_model_terbaik(terbaik, y_latih)

    skenario = {}
    for sid, (algo, pakai_smote) in SKENARIO.items():
        p_uji = model[sid].predict_proba(Xte)
        uji = metrics(y_uji, p_uji)
        latih = metrics(y_latih, model[sid].predict_proba(Xtr))
        c = terbaik[sid]['cv']
        skenario[sid] = {
            'scenario': sid,
            'algorithm': 'Logistic Regression' if algo == 'LR' else 'Random Forest',
            'uses_smote': pakai_smote,
            'hyperparameters': {k: v for k, v in terbaik[sid]['params'].items()},
            'cv': {k: float(c[k]) for k in c.index if k.endswith('_mean') or k.endswith('_std')},
            'status': seleksi['status'][sid],
            'setara': sid in seleksi['setara'],
            'aktif': sid == seleksi['model_aktif'],
            'test': _angka(uji),
            'train': _angka(latih),
            'roc_curve': titik_roc(y_uji, p_uji),
            'feature_scores': skor_fitur(algo, model[sid], prep.cols),
            'tuning_seconds': round(waktu_tuning[sid], 2),
            'final_seconds': round(waktu_final[sid], 2),
        }

    ringkasan = {
        'k_fold': K_FOLD, 'n_iter': n_iter, 'seed': SEED, 'threshold': THRESHOLD,
        'n_features': len(prep.cols), 'features': prep.cols,
        'n_train': int(len(y_latih)), 'n_test': int(len(y_uji)),
        'baseline_f1': float(seleksi['f1_baseline']),
        'model_aktif': seleksi['model_aktif'],
        'batas_setara': None if seleksi['batas_setara'] is None else float(seleksi['batas_setara']),
        'f1_teratas': None if seleksi['f1_teratas'] is None else float(seleksi['f1_teratas']),
        'se': None if seleksi['se'] is None else float(seleksi['se']),
        'total_seconds': round(time.time() - t_awal, 2),
        'scenarios': skenario,
    }
    tabel_cv = {sid: cv_hasil[sid].astype(object).where(cv_hasil[sid].notna(), None).to_dict('records')
                for sid in SKENARIO}
    return ringkasan, paket, tabel_cv
