import numpy as np
import pandas as pd

from .konfigurasi import KOLOM_UANG


class ChurnPrep:
    KOLOM_NUMERIK = ['vintage', 'age', 'dependents', 'city', 'customer_nw_category'] + KOLOM_UANG

    def fit(self, df):
        self.median = {c: df[c].median() for c in ['dependents', 'city']}
        self.ref_date = df['last_transaction'].max()
        hari = (self.ref_date - df['last_transaction']).dt.days.clip(lower=0)
        self.fill_days = hari.max() + 30
        self.cats = {c: sorted(df[c].fillna('Unknown').unique()) for c in ['gender', 'occupation']}
        F = self._fitur(df)
        self.cols = list(F.columns)
        self.bin_cols = [c for c in self.cols if c.startswith(('gender_', 'occupation_'))]
        self.num_cols = [c for c in self.cols if c not in self.bin_cols]
        self.mean = F[self.num_cols].mean()
        self.std = F[self.num_cols].std(ddof=0).replace(0, 1)
        return self

    def _fitur(self, df):
        f = df[self.KOLOM_NUMERIK].astype(float).copy()
        for c in ['dependents', 'city']:
            f[c] = f[c].fillna(self.median[c])
        lt = df['last_transaction']
        f['days_since_last_transaction'] = (self.ref_date - lt).dt.days.clip(lower=0).fillna(self.fill_days)
        for c in ['gender', 'occupation']:
            v = df[c].fillna('Unknown')
            for k in self.cats[c][1:]:
                f[c + '_' + k] = (v == k).astype(float)
        return f

    def transform(self, df):
        F = self._fitur(df)[self.cols].copy()
        F[self.num_cols] = (F[self.num_cols] - self.mean) / self.std
        return F.to_numpy(dtype=float)
