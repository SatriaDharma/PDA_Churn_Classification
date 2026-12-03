# Sumber sel notebook: daftar (tipe, isi)
CELLS = []
def md(s): CELLS.append(("md", s.strip("\n")))
def code(s): CELLS.append(("code", s.strip("\n")))

md("""
# Pengembangan Sistem Klasifikasi Customer Churn Nasabah Bank Menggunakan Logistic Regression dan Random Forest

**Notebook Pemodelan** — Kelompok 1

| Nama | NIM |
|---|---|
| I Putu Satria Dharma Wibawa | 2308561045 |
| Benedictus Albert Effendi | 2308561055 |
| Putu Aditya Dharma Widhidarsana | 2308561103 |
| Jeremy Vidinov Binsar | 2308561123 |

Empat skenario pengujian: **S1** Logistic Regression, **S2** Logistic Regression + SMOTE, **S3** Random Forest, **S4** Random Forest + SMOTE.
Seluruh tahap teknis (preprocessing, SMOTE, Logistic Regression, Random Forest, random search, cross-validation, dan metrik evaluasi) diimplementasikan manual dengan NumPy. Pandas hanya dipakai untuk mengolah tabel dan matplotlib untuk grafik.
""")

md("## 1. Persiapan")
code("""
import math
import os
import json
import pickle
import time

import numpy as np
import pandas as pd
import matplotlib.pyplot as plt

SEED = 42
THRESHOLD = 0.5
K_FOLD = 5

KOLOM_UANG = ['current_balance', 'previous_month_end_balance', 'average_monthly_balance_prevQ',
              'average_monthly_balance_prevQ2', 'current_month_credit', 'previous_month_credit',
              'current_month_debit', 'previous_month_debit', 'current_month_balance',
              'previous_month_balance']

N_ITER = __N_ITER__
RUANG_PENCARIAN = {
    'lr': {'c_min': 1e-3, 'c_max': 1e2, 'max_iter': 100},
    'rf': {'n_estimators': __RF_TREES__,
           'max_depth': [None, 10, 15, 20, 30],
           'min_samples_leaf': [3, 20],
           'max_features': ['sqrt', 'log2', 0.3]},
}
""")

md("## 2. Memuat dan Validasi Data")
code("""
df = pd.read_csv('churn_prediction.csv', parse_dates=['last_transaction'])
print('Baris, kolom      :', df.shape)
print('Duplikat baris    :', df.duplicated().sum())
print('Duplikat customer :', df['customer_id'].duplicated().sum())
print()
print(df.dtypes)
""")
code("""
print('Usia          : min', df['age'].min(), '| maks', df['age'].max(), '| < 18 tahun:', (df['age'] < 18).sum())
print('Dependents    : maks', df['dependents'].max())
print('Saldo negatif :', (df['current_balance'] < 0).sum())
print('Tanggal       :', df['last_transaction'].min().date(), 's.d.', df['last_transaction'].max().date())
print()
print('Nilai kosong:')
print(df.isna().sum()[lambda s: s > 0])
""")

md("## 3. Pembagian Data (Stratified 80/20)")
code("""
@@stratified_split@@


@@stratified_kfold@@
""")
code("""
y = df['churn'].to_numpy()
X = df.drop(columns='churn')

idx_latih, idx_uji = stratified_split(y, 0.20, SEED)
X_latih, y_latih = X.iloc[idx_latih].reset_index(drop=True), y[idx_latih]
X_uji, y_uji = X.iloc[idx_uji].reset_index(drop=True), y[idx_uji]

print('Data latih:', len(X_latih), '| churn %.2f%%' % (100 * y_latih.mean()))
print('Data uji  :', len(X_uji), '| churn %.2f%%' % (100 * y_uji.mean()))
""")

md("## 4. Eksplorasi Data (Data Latih)")
code("""
d = X_latih.assign(churn=y_latih)

print('Distribusi kelas:')
print(d['churn'].value_counts().rename({0: 'Tidak churn', 1: 'Churn'}))
print()
print('Churn rate berdasarkan ada/tidaknya transaksi terakhir:')
print(d.groupby(d['last_transaction'].isna())['churn'].mean().rename({False: 'Ada transaksi', True: 'Tanpa transaksi'}).round(4))
print()
print('Churn rate per occupation:')
print(d.groupby(d['occupation'].fillna('Unknown'))['churn'].mean().round(4))
""")
code("""
print('Rentang nilai kolom saldo, kredit, dan debit:')
print(X_latih[KOLOM_UANG].describe().loc[['min', '50%', 'max']].T.round(2))
""")

md("""
## 5. Preprocessing

Seluruh statistik (median, tanggal acuan, daftar kategori, rata-rata, dan simpangan baku) hanya dihitung dari data latih lewat `fit()`, lalu diterapkan ke data latih dan data uji lewat `transform()`.

| Tahap | Perlakuan |
|---|---|
| Missing value | `gender`, `occupation` → "Unknown"; `dependents`, `city` → median data latih |
| Feature engineering | `last_transaction` → `days_since_last_transaction` dari tanggal terbaru data latih (kosong → hari maksimum + 30) |
| Encoding | one-hot `gender` dan `occupation`, kategori pertama menurut abjad dibuang, kategori baru → semua nol |
| Seleksi atribut | `customer_id`, `branch_code`, `last_transaction` dibuang → 23 fitur (16 numerik, 7 biner) |
| Standarisasi | z-score pada 16 kolom numerik |
""")
code("""
@@ChurnPrep@@
""")
code("""
prep = ChurnPrep().fit(X_latih)
Xtr = prep.transform(X_latih)
Xte = prep.transform(X_uji)

print('Jumlah fitur :', Xtr.shape[1], '(%d numerik, %d biner)' % (len(prep.num_cols), len(prep.bin_cols)))
print('Data latih   :', Xtr.shape)
print('Data uji     :', Xte.shape)
print('NaN / inf    :', int(np.isnan(Xtr).sum() + np.isnan(Xte).sum()), '/', int(np.isinf(Xtr).sum() + np.isinf(Xte).sum()))
print()
print(prep.cols)
""")

md("""
## 6. SMOTE

Untuk setiap data minoritas dicari `k = 5` tetangga terdekat (jarak Euclidean) di antara data minoritas. Data sintetis dibentuk dengan `x_baru = x_i + gap · (x_tetangga − x_i)`, dengan `gap` acak pada [0, 1], sampai jumlah kelas churn sama dengan kelas tidak churn (rasio 1:1).
""")
code("""
@@smote@@
""")
code("""
Xtr_smote, ytr_smote = smote(Xtr, y_latih, k=5, ratio=1.0)

print('Sebelum SMOTE : tidak churn =', (y_latih == 0).sum(), '| churn =', (y_latih == 1).sum())
print('Sesudah SMOTE : tidak churn =', (ytr_smote == 0).sum(), '| churn =', (ytr_smote == 1).sum())
print('Ukuran data latih setelah SMOTE:', Xtr_smote.shape)
""")

md("""
## 7. Logistic Regression

Probabilitas churn `p = σ(w·x + b)` dengan fungsi sigmoid. Parameter diperoleh dengan meminimalkan log-loss berpenalti L2, `J(w) = ½‖w‖² + C · Σ log-loss`, memakai metode Newton-Raphson dengan backtracking. Intercept tidak dipenalti.
""")
code("""
@@LogisticRegressionManual@@
""")

md("""
## 8. Random Forest

Setiap pohon dilatih pada sampel bootstrap dan, pada setiap node, hanya mempertimbangkan sebagian fitur yang dipilih acak (`max_features`). Pemisahan dipilih dari penurunan impuritas Gini terbesar, dengan syarat `min_samples_leaf` terpenuhi. Agar pencarian pemisahan cepat, tiap fitur dikelompokkan ke 32 interval kuantil dan kandidat pemisahan berada di batas interval. Probabilitas churn adalah rata-rata proporsi kelas churn pada daun seluruh pohon, dan label churn jika probabilitas ≥ 0,5.
""")
code("""
@@RandomForestManual@@
""")

md("""
## 9. Metrik Evaluasi

Kelas positif adalah churn (1), diprediksi churn jika probabilitas ≥ 0,5. ROC-AUC dihitung dari peringkat probabilitas (statistik Mann-Whitney).
""")
code("""
@@confusion@@


@@roc_auc@@


@@roc_curve@@


@@metrics@@
""")

md("""
## 10. Hyperparameter Tuning

Random search dengan stratified 5-fold cross-validation pada data latih, skor utama adalah F1-score kelas churn. Ruang pencarian sama untuk skenario dengan dan tanpa SMOTE (nilainya diatur pada sel konfigurasi `N_ITER` dan `RUANG_PENCARIAN`), dan `class_weight` tidak dipakai agar S1 dan S3 tetap menjadi pembanding tanpa penanganan imbalance.
Di setiap lipatan, preprocessing (median, tanggal acuan, kategori, scaler) di-fit hanya pada bagian latih lipatan, dan SMOTE (S2, S4) hanya diterapkan pada bagian latih lipatan. Lipatan validasi tetap data asli.
""")
code("""
SKENARIO = {'S1': ('LR', False), 'S2': ('LR', True), 'S3': ('RF', False), 'S4': ('RF', True)}
NAMA = {'S1': 'Logistic Regression', 'S2': 'Logistic Regression + SMOTE',
        'S3': 'Random Forest', 'S4': 'Random Forest + SMOTE'}


@@ruang_pencarian@@


@@buat_model@@


@@siapkan_lipatan@@


@@random_search@@


def cetak_progres(sid, n, total, f1, detik):
    if n is not None:
        print('%s kandidat %2d/%d | F1 CV = %.4f | %.0f detik' % (sid, n, total, f1, detik))
""")
code("""
lipatan = {False: siapkan_lipatan(X_latih, y_latih, False),
           True: siapkan_lipatan(X_latih, y_latih, True)}
kandidat = {'LR': ruang_pencarian('LR', N_ITER, RUANG_PENCARIAN), 'RF': ruang_pencarian('RF', N_ITER, RUANG_PENCARIAN)}

cv_hasil, terbaik, waktu_tuning = {}, {}, {}
for sid, (algo, pakai_smote) in SKENARIO.items():
    t0 = time.time()
    cv = random_search(sid, algo, lipatan[pakai_smote], kandidat[algo], lapor=cetak_progres)
    waktu_tuning[sid] = time.time() - t0
    cv_hasil[sid] = cv
    i = int(cv['f1_mean'].idxmax())
    terbaik[sid] = {'index': i, 'params': kandidat[algo][i], 'cv': cv.loc[i]}
    print('>>> %s selesai dalam %.1f menit\\n' % (sid, waktu_tuning[sid] / 60))
""")
code("""
ringkas = []
for sid in SKENARIO:
    c = terbaik[sid]['cv']
    ringkas.append({'Skenario': sid, 'Model': NAMA[sid],
                    'F1 CV': '%.4f ± %.4f' % (c['f1_mean'], c['f1_std']),
                    'Recall CV': '%.4f' % c['recall_mean'],
                    'Precision CV': '%.4f' % c['precision_mean'],
                    'ROC-AUC CV': '%.4f' % c['roc_auc_mean'],
                    'Waktu (menit)': round(waktu_tuning[sid] / 60, 1)})
print(pd.DataFrame(ringkas).to_string(index=False))
print()
for sid in SKENARIO:
    print(sid, 'hyperparameter terbaik:', terbaik[sid]['params'])
""")

md("## 11. Pelatihan Model Akhir")
code("""
t0 = time.time()
model = {}
for sid, (algo, pakai_smote) in SKENARIO.items():
    A, ya = (Xtr_smote, ytr_smote) if pakai_smote else (Xtr, y_latih)
    model[sid] = buat_model(algo, terbaik[sid]['params']).fit(A, ya)
    print(sid, 'dilatih pada', A.shape[0], 'baris')
waktu_final = time.time() - t0
print('Waktu pelatihan akhir: %.1f menit' % (waktu_final / 60))
print('Total waktu tuning + pelatihan: %.1f menit' % ((sum(waktu_tuning.values()) + waktu_final) / 60))
""")

md("## 12. Evaluasi pada Data Uji")
code("""
prob_uji = {sid: model[sid].predict_proba(Xte) for sid in SKENARIO}
hasil_uji = {sid: metrics(y_uji, prob_uji[sid]) for sid in SKENARIO}
hasil_latih = {sid: metrics(y_latih, model[sid].predict_proba(Xtr)) for sid in SKENARIO}

tabel = pd.DataFrame({
    sid: {'TP': h['tp'], 'TN': h['tn'], 'FP': h['fp'], 'FN': h['fn'], 'Accuracy': h['accuracy'],
          'Precision': h['precision'], 'Recall': h['recall'], 'F1-score': h['f1'], 'ROC-AUC': h['roc_auc']}
    for sid, h in hasil_uji.items()}).T
tabel[['TP', 'TN', 'FP', 'FN']] = tabel[['TP', 'TN', 'FP', 'FN']].astype(int)
print('Total data uji:', len(y_uji))
print(tabel.round(4).to_string())
""")
code("""
fig, ax = plt.subplots(1, 4, figsize=(15, 3.6))
for a, sid in zip(ax, SKENARIO):
    h = hasil_uji[sid]
    cm = np.array([[h['tn'], h['fp']], [h['fn'], h['tp']]])
    a.imshow(cm, cmap='Blues')
    for i in range(2):
        for j in range(2):
            a.text(j, i, cm[i, j], ha='center', va='center', color='white' if cm[i, j] > cm.max() / 2 else 'black')
    a.set_xticks([0, 1], ['Tidak churn', 'Churn'])
    a.set_yticks([0, 1], ['Tidak churn', 'Churn'])
    a.set_xlabel('Prediksi')
    a.set_ylabel('Aktual')
    a.set_title(sid)
plt.tight_layout()
plt.show()

plt.figure(figsize=(5, 4.5))
for sid in SKENARIO:
    fpr, tpr = roc_curve(y_uji, prob_uji[sid])
    plt.plot(fpr, tpr, label='%s (AUC = %.3f)' % (sid, hasil_uji[sid]['roc_auc']))
plt.plot([0, 1], [0, 1], 'k--', linewidth=0.8)
plt.xlabel('False Positive Rate')
plt.ylabel('True Positive Rate')
plt.legend()
plt.tight_layout()
plt.show()
""")
code("""
selisih = pd.DataFrame({
    'F1 latih': {s: hasil_latih[s]['f1'] for s in SKENARIO},
    'F1 uji': {s: hasil_uji[s]['f1'] for s in SKENARIO}})
selisih['Selisih'] = selisih['F1 latih'] - selisih['F1 uji']
selisih['Indikasi overfitting (> 0,10)'] = np.where(selisih['Selisih'] > 0.10, 'Ya', 'Tidak')
print('Indikasi overfitting:')
print(selisih.round(4).to_string())

metrik = ['accuracy', 'precision', 'recall', 'f1', 'roc_auc']
pengaruh = pd.DataFrame({
    'LR (S2 - S1)': {m: hasil_uji['S2'][m] - hasil_uji['S1'][m] for m in metrik},
    'RF (S4 - S3)': {m: hasil_uji['S4'][m] - hasil_uji['S3'][m] for m in metrik}})
print()
print('Pengaruh SMOTE pada data uji:')
print(pengaruh.round(4).to_string())
""")
code("""
kolom = prep.cols
koef = pd.Series(model['S2'].coef_, index=kolom).sort_values(key=abs, ascending=False).head(10)
penting = pd.Series(model['S4'].feature_importances_, index=kolom).sort_values(ascending=False).head(10)
print('10 koefisien terbesar Logistic Regression (S2, fitur terstandarisasi):')
print(koef.round(4).to_string())
print()
print('10 fitur terpenting Random Forest (S4, penurunan impuritas Gini):')
print(penting.round(4).to_string())
""")

md("""
## 13. Pemilihan Model Terbaik

Aturan ditetapkan sebelum melihat data uji dan hanya memakai skor cross-validation pada data latih:

1. **Kelayakan:** ROC-AUC CV > 0,5 dan F1 CV > F1 baseline "tebak semua churn" (`2p / (1 + p)`, `p` = proporsi churn data latih). Skenario yang tidak memenuhi ditandai "Tidak Layak".
2. **Kriteria utama:** F1 CV rata-rata tertinggi. Skenario layak dengan selisih ≤ 1 standard error (std antar-fold ÷ √5) dari yang tertinggi dianggap setara.
3. **Pemutus berurutan** di antara skenario setara: recall CV tertinggi, lalu ROC-AUC CV tertinggi, lalu kesederhanaan (S1, S2, S3, S4).

Hasil data uji hanya dilaporkan dan tidak memengaruhi keputusan.
""")
code("""
@@pilih_model_terbaik@@


seleksi_hasil = pilih_model_terbaik(terbaik, y_latih)
status, model_aktif = seleksi_hasil['status'], seleksi_hasil['model_aktif']
layak, setara = seleksi_hasil['layak'], seleksi_hasil['setara']
print('F1 baseline "tebak semua churn": %.4f' % seleksi_hasil['f1_baseline'])

seleksi = pd.DataFrame({
    'Status': status,
    'F1 CV': {s: terbaik[s]['cv']['f1_mean'] for s in SKENARIO},
    'Recall CV': {s: terbaik[s]['cv']['recall_mean'] for s in SKENARIO},
    'ROC-AUC CV': {s: terbaik[s]['cv']['roc_auc_mean'] for s in SKENARIO},
    'Setara teratas': {s: ('Ya' if s in setara else '-') for s in SKENARIO},
    'Aktif': {s: ('Ya' if s == model_aktif else '-') for s in SKENARIO}})
print(seleksi.round(4).to_string())
if model_aktif:
    print('\\nBatas setara: F1 CV >= %.4f (F1 tertinggi %.4f - 1 SE %.4f)' % (seleksi_hasil['batas_setara'], seleksi_hasil['f1_teratas'], seleksi_hasil['se']))
    print('Model terbaik untuk sistem: %s (%s)' % (model_aktif, NAMA[model_aktif]))
else:
    print('Tidak ada skenario yang layak, model aktif tidak ditetapkan.')
""")

md("## 14. Penyimpanan Model")
code("""
os.makedirs('model_churn', exist_ok=True)
for sid in SKENARIO:
    with open('model_churn/%s.pkl' % sid, 'wb') as f:
        pickle.dump({'prep': prep, 'model': model[sid], 'threshold': THRESHOLD}, f)

metadata = {}
for sid in SKENARIO:
    c = terbaik[sid]['cv']
    metadata[sid] = {
        'nama': NAMA[sid],
        'hyperparameter': terbaik[sid]['params'],
        'cv': {k: float(c[k]) for k in c.index if k.endswith('_mean') or k.endswith('_std')},
        'uji': {k: float(v) for k, v in hasil_uji[sid].items()},
        'status': status[sid],
        'aktif': sid == model_aktif,
        'waktu_tuning_detik': round(waktu_tuning[sid], 1)}
metadata['fitur'] = prep.cols
metadata['model_aktif'] = model_aktif
with open('model_churn/metadata.json', 'w') as f:
    json.dump(metadata, f, indent=2, default=str)

for sid in SKENARIO:
    cv_hasil[sid].to_csv('model_churn/cv_results_%s.csv' % sid, index=False)
print(sorted(os.listdir('model_churn')))
""")

md("## 15. Prediksi Satu Nasabah")
code("""
INPUT_MENTAH = ['vintage', 'age', 'gender', 'dependents', 'occupation', 'city', 'customer_nw_category',
                'current_balance', 'previous_month_end_balance', 'average_monthly_balance_prevQ',
                'average_monthly_balance_prevQ2', 'current_month_credit', 'previous_month_credit',
                'current_month_debit', 'previous_month_debit', 'current_month_balance',
                'previous_month_balance', 'last_transaction']


def prediksi_nasabah(data, skenario):
    paket = pickle.load(open('model_churn/%s.pkl' % skenario, 'rb'))
    baris = pd.DataFrame([{k: data.get(k, np.nan) for k in INPUT_MENTAH}])
    baris['last_transaction'] = pd.to_datetime(baris['last_transaction'])
    p = float(paket['model'].predict_proba(paket['prep'].transform(baris))[0])
    return p, ('Churn' if p >= paket['threshold'] else 'Tidak Churn')


contoh = X_uji.iloc[0][INPUT_MENTAH].to_dict()
p, label = prediksi_nasabah(contoh, model_aktif)
print('Model     :', model_aktif)
print('Input     :', contoh)
print('Probabilitas churn : %.4f' % p)
print('Prediksi           :', label)
print('Aktual             :', 'Churn' if y_uji[0] == 1 else 'Tidak Churn')
""")

md("## 16. Uji Reproduktibilitas")
code("""
algo, pakai_smote = SKENARIO[model_aktif]
A, ya = (Xtr_smote, ytr_smote) if pakai_smote else (Xtr, y_latih)
ulang = buat_model(algo, terbaik[model_aktif]['params']).fit(A, ya)
metrik_ulang = metrics(y_uji, ulang.predict_proba(Xte))

for m in ['accuracy', 'precision', 'recall', 'f1', 'roc_auc']:
    print('%-10s pelatihan 1 = %.3f | pelatihan ulang = %.3f' % (m, hasil_uji[model_aktif][m], metrik_ulang[m]))
sama = all(round(hasil_uji[model_aktif][m], 3) == round(metrik_ulang[m], 3)
           for m in ['accuracy', 'precision', 'recall', 'f1', 'roc_auc'])
print('\\nLima metrik identik hingga tiga desimal:', 'Ya' if sama else 'Tidak')
""")

md("## 17. Kesimpulan")
code("""
h = hasil_uji[model_aktif]
print('Model terbaik untuk sistem: %s (%s)' % (model_aktif, NAMA[model_aktif]))
print('Hyperparameter            :', terbaik[model_aktif]['params'])
print('Kinerja pada data uji      : accuracy %.4f | precision %.4f | recall %.4f | F1 %.4f | ROC-AUC %.4f'
      % (h['accuracy'], h['precision'], h['recall'], h['f1'], h['roc_auc']))
print()
print('Pengaruh SMOTE pada recall churn : LR %+.4f | RF %+.4f' % (pengaruh.loc['recall', 'LR (S2 - S1)'], pengaruh.loc['recall', 'RF (S4 - S3)']))
print('Pengaruh SMOTE pada precision    : LR %+.4f | RF %+.4f' % (pengaruh.loc['precision', 'LR (S2 - S1)'], pengaruh.loc['precision', 'RF (S4 - S3)']))
print('Pengaruh SMOTE pada F1 churn     : LR %+.4f | RF %+.4f' % (pengaruh.loc['f1', 'LR (S2 - S1)'], pengaruh.loc['f1', 'RF (S4 - S3)']))
print('Pengaruh SMOTE pada ROC-AUC      : LR %+.4f | RF %+.4f' % (pengaruh.loc['roc_auc', 'LR (S2 - S1)'], pengaruh.loc['roc_auc', 'RF (S4 - S3)']))
""")
