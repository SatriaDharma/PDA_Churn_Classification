import numpy as np

from .konfigurasi import SEED


def smote(X, y, k=5, ratio=1.0, seed=SEED):
    rng = np.random.default_rng(seed)
    Xm = X[y == 1]
    n_min = len(Xm)
    n_baru = int(round((y == 0).sum() * ratio)) - n_min

    kuadrat = (Xm ** 2).sum(axis=1)
    jarak = kuadrat[:, None] + kuadrat[None, :] - 2 * Xm @ Xm.T
    np.fill_diagonal(jarak, np.inf)
    tetangga = np.argpartition(jarak, k, axis=1)[:, :k]

    i = rng.integers(0, n_min, n_baru)
    j = tetangga[i, rng.integers(0, k, n_baru)]
    gap = rng.random((n_baru, 1))
    X_sintetis = Xm[i] + gap * (Xm[j] - Xm[i])
    return np.vstack([X, X_sintetis]), np.concatenate([y, np.ones(n_baru, dtype=y.dtype)])
