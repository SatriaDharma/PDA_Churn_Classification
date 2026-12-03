"""Laporan hasil tujuh tahap preprocessing untuk halaman Preprocessing di Laravel."""

import numpy as np

BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus',
         'September', 'Oktober', 'November', 'Desember']


def fmt(x, dec=0):
    s = f'{x:,.{dec}f}'.replace(',', '#').replace('.', ',').replace('#', '.')
    if dec > 0 and ',' in s:
        s = s.rstrip('0').rstrip(',')
    return s


def tanggal_id(ts):
    return f'{ts.day} {BULAN[ts.month - 1]} {ts.year}'


def laporan_tahap(df, y_latih, y_uji, prep, jumlah_smote):
    """df: seluruh dataset mentah (21 kolom). jumlah_smote: (n_tidak_churn, n_churn) setelah SMOTE."""
    total = len(df)
    n_latih, n_uji = len(y_latih), len(y_uji)
    latih = {0: int((y_latih == 0).sum()), 1: int((y_latih == 1).sum())}
    uji = {0: int((y_uji == 0).sum()), 1: int((y_uji == 1).sum())}
    miss = {c: int(df[c].isna().sum()) for c in ['gender', 'occupation', 'dependents', 'city']}
    nat = int(df['last_transaction'].isna().sum())
    max_days = int(prep.fill_days - 30)
    n_bin, n_num = len(prep.bin_cols), len(prep.num_cols)
    pct = lambda a, b: (fmt(a / b * 100, 1) + '%') if b else '–'

    st = {}
    st[1] = {
        'ringkas': f'Nilai kosong {fmt(sum(miss.values()))} sel → 0',
        'rincian': [
            ['gender', f'{fmt(miss["gender"])} kosong → "Unknown"'],
            ['occupation', f'{fmt(miss["occupation"])} kosong → "Unknown"'],
            ['dependents', f'{fmt(miss["dependents"])} kosong → median = {fmt(prep.median["dependents"], 2)} (data latih)'],
            ['city', f'{fmt(miss["city"])} kosong → median = {fmt(prep.median["city"], 2)} (data latih)'],
        ],
    }
    st[2] = {
        'ringkas': 'days_since_last_transaction terbentuk',
        'rincian': [
            ['Tanggal referensi (transaksi terbaru data latih)', tanggal_id(prep.ref_date)],
            ['Selisih hari terbesar (max_days)', f'{max_days} hari'],
            ['Nasabah tanpa transaksi ("NaT")', f'{fmt(nat)} → {max_days + 30} hari'],
        ],
    }
    st[3] = {
        'ringkas': f'{n_bin} kolom biner (kategori pertama dihapus)',
        'rincian': [
            ['Kolom hasil one-hot', ', '.join(prep.bin_cols)],
            ['Kategori acuan', f'gender = {prep.cats["gender"][0]}, occupation = {prep.cats["occupation"][0]}'],
        ],
    }
    st[4] = {
        'ringkas': f'{n_num + n_bin} fitur: {n_num} numerik + {n_bin} biner',
        'rincian': [
            ['Atribut dihapus', 'customer_id, branch_code, last_transaction'],
            ['Jumlah baris', f'{fmt(total)} (tetap)'],
        ],
    }
    st[5] = {
        'ringkas': f'Latih {fmt(n_latih)} · Uji {fmt(n_uji)}',
        'rincian': [
            ['Data latih', f'{fmt(n_latih)} baris, churn {pct(latih[1], n_latih)}'],
            ['Data uji', f'{fmt(n_uji)} baris, churn {pct(uji[1], n_uji)}'],
            ['Pengaturan', 'test_size = 0,2; stratify = churn; random_state = 42'],
        ],
    }
    st[6] = {
        'ringkas': f'{n_num} fitur numerik distandarisasi',
        'rincian': [
            ['Dasar perhitungan', 'mean dan simpangan baku data latih'],
            ['Tidak distandarisasi', f'{n_bin} kolom biner'],
        ],
    }
    st[7] = {
        'ringkas': f'Data latih {fmt(sum(jumlah_smote))} baris (seimbang)',
        'rincian': [
            ['Data latih sebelum', f'{fmt(latih[0])} tidak churn / {fmt(latih[1])} churn'],
            ['Data latih sesudah', f'{fmt(jumlah_smote[0])} tidak churn / {fmt(jumlah_smote[1])} churn'],
            ['Pengaturan', 'k_neighbors = 5; rasio 1:1; dipakai skenario S2 dan S4'],
            ['Data uji', f'{fmt(uji[0])} / {fmt(uji[1])} (tidak diubah)'],
        ],
    }
    return {
        'stages': st,
        'split': {'train': latih, 'test': uji, 'n_train': n_latih, 'n_test': n_uji},
        'train_after': {0: int(jumlah_smote[0]), 1: int(jumlah_smote[1])},
        'smote': True,
        'n_features': n_num + n_bin,
    }
