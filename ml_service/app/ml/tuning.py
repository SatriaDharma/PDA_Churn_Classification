import math
import time

import numpy as np
import pandas as pd

from .konfigurasi import K_FOLD, SEED
from .logistic_regression import LogisticRegressionManual
from .metrics import metrics
from .preprocessing import ChurnPrep
from .random_forest import RandomForestManual
from .smote import smote
from .split import stratified_kfold


def ruang_pencarian(algo, n_iter, ruang, seed=SEED):
    rng = np.random.default_rng(seed)
    kandidat = []
    for _ in range(n_iter):
        if algo == 'LR':
            r = ruang['lr']
            kandidat.append({'C': float(10 ** rng.uniform(math.log10(r['c_min']), math.log10(r['c_max']))),
                             'max_iter': int(r['max_iter'])})
        else:
            r = ruang['rf']
            kandidat.append({'n_estimators': int(r['n_estimators'][rng.integers(len(r['n_estimators']))]),
                             'max_depth': r['max_depth'][rng.integers(len(r['max_depth']))],
                             'min_samples_leaf': int(rng.integers(r['min_samples_leaf'][0], r['min_samples_leaf'][1] + 1)),
                             'max_features': r['max_features'][rng.integers(len(r['max_features']))]})
    return kandidat


def buat_model(algo, p):
    if algo == 'LR':
        return LogisticRegressionManual(C=p['C'], max_iter=p['max_iter'])
    return RandomForestManual(n_estimators=p['n_estimators'], max_depth=p['max_depth'],
                              min_samples_leaf=p['min_samples_leaf'], max_features=p['max_features'])


def siapkan_lipatan(X_mentah, y, pakai_smote):
    data = []
    for tr, va in stratified_kfold(y, K_FOLD, SEED):
        pp = ChurnPrep().fit(X_mentah.iloc[tr])
        A, ya = pp.transform(X_mentah.iloc[tr]), y[tr]
        if pakai_smote:
            A, ya = smote(A, ya, k=5, ratio=1.0)
        data.append((A, ya, pp.transform(X_mentah.iloc[va]), y[va]))
    return data


def random_search(sid, algo, lipatan, kandidat, lapor=None):
    baris = []
    for n, p in enumerate(kandidat, 1):
        t0 = time.time()
        skor = {k: [] for k in ['f1', 'recall', 'precision', 'roc_auc']}
        for A, ya, Bv, yb in lipatan:
            m = buat_model(algo, p).fit(A, ya)
            hasil = metrics(yb, m.predict_proba(Bv))
            for k in skor:
                skor[k].append(hasil[k])
        baris.append({**p, **{k + '_mean': np.mean(v) for k, v in skor.items()},
                      **{k + '_std': np.std(v) for k, v in skor.items()}})
        if lapor:
            lapor(sid, n, len(kandidat), baris[-1]['f1_mean'], time.time() - t0)
    return pd.DataFrame(baris)
