import math

from .konfigurasi import K_FOLD, SKENARIO


def pilih_model_terbaik(terbaik, y_latih, k_fold=K_FOLD):
    p_churn = y_latih.mean()
    f1_baseline = 2 * p_churn / (1 + p_churn)

    status = {}
    for sid in SKENARIO:
        c = terbaik[sid]['cv']
        status[sid] = 'Layak' if (c['roc_auc_mean'] > 0.5 and c['f1_mean'] > f1_baseline) else 'Tidak Layak'

    layak = [s for s in SKENARIO if status[s] == 'Layak']
    hasil = {'f1_baseline': f1_baseline, 'status': status, 'layak': layak,
             'setara': [], 'model_aktif': None, 'f1_teratas': None, 'se': None, 'batas_setara': None}
    if not layak:
        return hasil

    f1_teratas = max(terbaik[s]['cv']['f1_mean'] for s in layak)
    s_teratas = max(layak, key=lambda s: terbaik[s]['cv']['f1_mean'])
    se = terbaik[s_teratas]['cv']['f1_std'] / math.sqrt(k_fold)
    setara = [s for s in layak if terbaik[s]['cv']['f1_mean'] >= f1_teratas - se]
    aktif = sorted(setara, key=lambda s: (-round(terbaik[s]['cv']['recall_mean'], 3),
                                          -round(terbaik[s]['cv']['roc_auc_mean'], 3), s))[0]
    hasil.update({'setara': setara, 'model_aktif': aktif, 'f1_teratas': f1_teratas,
                  'se': se, 'batas_setara': f1_teratas - se})
    return hasil
