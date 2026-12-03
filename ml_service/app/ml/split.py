import math

import numpy as np


def stratified_split(y, test_size, seed):
    rng = np.random.default_rng(seed)
    n_test = math.ceil(len(y) * test_size - 1e-9)
    kelas = np.unique(y)
    raw = {c: (y == c).sum() * test_size for c in kelas}
    n_te = {c: int(math.floor(raw[c] + 1e-9)) for c in kelas}
    sisa = n_test - sum(n_te.values())
    for c in sorted(kelas, key=lambda c: raw[c] - n_te[c], reverse=True)[:sisa]:
        n_te[c] += 1
    tr, te = [], []
    for c in kelas:
        idx = np.where(y == c)[0]
        rng.shuffle(idx)
        te.extend(idx[:n_te[c]])
        tr.extend(idx[n_te[c]:])
    return np.sort(tr), np.sort(te)


def stratified_kfold(y, k, seed):
    rng = np.random.default_rng(seed)
    bagian = [[] for _ in range(k)]
    for c in np.unique(y):
        idx = np.where(y == c)[0]
        rng.shuffle(idx)
        for i, part in enumerate(np.array_split(idx, k)):
            bagian[i].extend(part)
    hasil = []
    for i in range(k):
        va = np.sort(np.array(bagian[i]))
        tr = np.sort(np.concatenate([np.array(bagian[j]) for j in range(k) if j != i]))
        hasil.append((tr, va))
    return hasil
