import math

import numpy as np

from .konfigurasi import SEED


class RandomForestManual:
    def __init__(self, n_estimators=100, max_depth=None, min_samples_leaf=1,
                 max_features='sqrt', n_bins=32, seed=SEED):
        self.n_estimators = n_estimators
        self.max_depth = max_depth
        self.min_samples_leaf = min_samples_leaf
        self.max_features = max_features
        self.n_bins = n_bins
        self.seed = seed

    def _bin(self, X):
        return np.column_stack([np.searchsorted(e, X[:, j], side='left')
                                for j, e in enumerate(self.edges)]).astype(np.uint8)

    def fit(self, X, y):
        n, F = X.shape
        self.edges = [np.unique(np.quantile(X[:, j], np.linspace(0, 1, self.n_bins + 1)[1:-1]))
                      for j in range(F)]
        Xb = self._bin(X)
        if self.max_features == 'sqrt':
            mf = int(math.sqrt(F))
        elif self.max_features == 'log2':
            mf = int(math.log2(F))
        else:
            mf = int(self.max_features * F)
        self.mf = max(1, mf)
        y = y.astype(np.int64)
        rng = np.random.default_rng(self.seed)
        self.trees = []
        total_imp = np.zeros(F)
        for _ in range(self.n_estimators):
            w = np.bincount(rng.integers(0, n, n), minlength=n).astype(float)
            ada = w > 0
            pohon, imp = self._tanam_pohon(Xb[ada], y[ada], w[ada], rng)
            self.trees.append(pohon)
            if imp.sum() > 0:
                total_imp += imp / imp.sum()
        self.feature_importances_ = total_imp / max(total_imp.sum(), 1e-12)
        return self

    def _tanam_pohon(self, Xb, y, w, rng):
        m, F = Xb.shape
        B = self.n_bins
        msl = self.min_samples_leaf
        maks = self.max_depth if self.max_depth is not None else 10 ** 6
        Xa, ya, wa = Xb, y, w
        Xa2 = Xa.astype(np.int64) * 2 + ya[:, None]
        loc = np.zeros(m, dtype=np.int64)
        K, n_node, depth = 1, 1, 0
        L_feat, L_thr, L_kiri, L_kanan, L_nilai = [], [], [], [], []
        penting = np.zeros(F)

        while K > 0:
            dasar = loc * (B * 2)
            hist = np.empty((F, K, B, 2))
            for f in range(F):
                hist[f] = np.bincount(dasar + Xa2[:, f], weights=wa, minlength=K * B * 2).reshape(K, B, 2)
            tot = hist[0].sum(axis=1)
            n0, n1 = tot[:, 0], tot[:, 1]
            n = n0 + n1
            L_nilai.append(n1 / n)

            feat = np.full(K, -1, dtype=np.int64)
            thr = np.zeros(K, dtype=np.int64)
            kiri = np.full(K, -1, dtype=np.int64)
            kanan = np.full(K, -1, dtype=np.int64)
            pecah = np.zeros(K, dtype=bool)

            if depth < maks:
                cum = np.cumsum(hist, axis=2)
                a0, a1 = cum[..., 0], cum[..., 1]
                na = a0 + a1
                b0, b1 = n0[None, :, None] - a0, n1[None, :, None] - a1
                nb = b0 + b1
                with np.errstate(divide='ignore', invalid='ignore'):
                    skor = (a0 ** 2 + a1 ** 2) / na + (b0 ** 2 + b1 ** 2) / nb
                skor[(na < msl) | (nb < msl)] = -np.inf
                terpilih = np.argpartition(rng.random((K, F)), self.mf - 1, axis=1)[:, :self.mf]
                boleh = np.zeros((K, F), dtype=bool)
                boleh[np.arange(K)[:, None], terpilih] = True
                skor[~boleh.T[:, :, None].repeat(B, axis=2)] = -np.inf
                st = skor.transpose(1, 0, 2).reshape(K, F * B)
                terbaik = st.argmax(axis=1)
                skor_terbaik = st[np.arange(K), terbaik]
                induk = (n0 ** 2 + n1 ** 2) / n
                pecah = np.isfinite(skor_terbaik) & (skor_terbaik > induk + 1e-9)
                feat[pecah] = (terbaik // B)[pecah]
                thr[pecah] = (terbaik % B)[pecah]
                penting += np.bincount(feat[pecah], weights=(skor_terbaik - induk)[pecah], minlength=F)

            S = int(pecah.sum())
            urut = np.cumsum(pecah) - 1
            kiri[pecah] = n_node + 2 * urut[pecah]
            kanan[pecah] = kiri[pecah] + 1
            L_feat.append(feat)
            L_thr.append(thr)
            L_kiri.append(kiri)
            L_kanan.append(kanan)
            n_node += 2 * S
            if S == 0:
                break

            lanjut = pecah[loc]
            Xa, ya, wa, Xa2, loc = Xa[lanjut], ya[lanjut], wa[lanjut], Xa2[lanjut], loc[lanjut]
            ke_kiri = Xa[np.arange(len(loc)), feat[loc]] <= thr[loc]
            loc = 2 * urut[loc] + (~ke_kiri).astype(np.int64)
            K = 2 * S
            depth += 1

        pohon = (np.concatenate(L_feat), np.concatenate(L_thr), np.concatenate(L_kiri),
                 np.concatenate(L_kanan), np.concatenate(L_nilai))
        return pohon, penting

    def predict_proba(self, X):
        Xb = self._bin(X)
        n = len(Xb)
        baris = np.arange(n)
        total = np.zeros(n)
        for feat, thr, kiri, kanan, nilai in self.trees:
            node = np.zeros(n, dtype=np.int64)
            while True:
                f = feat[node]
                aktif = f >= 0
                if not aktif.any():
                    break
                lanjut = np.where(Xb[baris, np.where(aktif, f, 0)] <= thr[node], kiri[node], kanan[node])
                node = np.where(aktif, lanjut, node)
            total += nilai[node]
        return total / len(self.trees)
