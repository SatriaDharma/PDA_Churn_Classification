import numpy as np

from .konfigurasi import THRESHOLD


def confusion(y, pred):
    tp = int(((y == 1) & (pred == 1)).sum())
    tn = int(((y == 0) & (pred == 0)).sum())
    fp = int(((y == 0) & (pred == 1)).sum())
    fn = int(((y == 1) & (pred == 0)).sum())
    return tp, tn, fp, fn


def roc_auc(y, p):
    urut = np.argsort(p, kind='mergesort')
    nilai, awal, jumlah = np.unique(p[urut], return_index=True, return_counts=True)
    peringkat = np.empty(len(p))
    peringkat[urut] = np.repeat(awal + (jumlah + 1) / 2, jumlah)
    n1 = (y == 1).sum()
    n0 = len(y) - n1
    return (peringkat[y == 1].sum() - n1 * (n1 + 1) / 2) / (n0 * n1)


def roc_curve(y, p):
    urut = np.argsort(-p, kind='mergesort')
    ys = y[urut]
    tpr = np.concatenate([[0], np.cumsum(ys) / ys.sum()])
    fpr = np.concatenate([[0], np.cumsum(1 - ys) / (len(ys) - ys.sum())])
    return fpr, tpr


def metrics(y, p, thr=THRESHOLD):
    tp, tn, fp, fn = confusion(y, (p >= thr).astype(int))
    acc = (tp + tn) / (tp + tn + fp + fn)
    prec = tp / (tp + fp) if tp + fp else 0.0
    rec = tp / (tp + fn) if tp + fn else 0.0
    f1 = 2 * prec * rec / (prec + rec) if prec + rec else 0.0
    return {'accuracy': acc, 'precision': prec, 'recall': rec, 'f1': f1,
            'roc_auc': roc_auc(y, p), 'tp': tp, 'tn': tn, 'fp': fp, 'fn': fn}
