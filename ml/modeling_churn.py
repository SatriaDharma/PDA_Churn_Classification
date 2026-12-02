"""
Pelatihan dan evaluasi model churn: Logistic Regression dan Random Forest,
masing-masing tanpa dan dengan SMOTE (S1 sampai S4).

Jalankan preprocessing_churn.py lebih dulu. Tabel hasil, grafik, dan model
terbaik disimpan ke folder Dataset/hasil.
"""

import json
import pickle
import time
import warnings
from pathlib import Path

import matplotlib
matplotlib.use("Agg")  # grafik langsung disimpan ke file
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import roc_auc_score, roc_curve

# sklearn 1.9 memberi FutureWarning untuk parameter penalty
warnings.filterwarnings("ignore", category=FutureWarning)

DATA_DIR = Path(__file__).resolve().parent / "Dataset"
HASIL_DIR = DATA_DIR / "hasil"
HASIL_DIR.mkdir(exist_ok=True)

# churn jika p >= 0,5
AMBANG = 0.5
BATAS_OVERFIT = 0.10

# konfigurasi tetap tanpa tuning, sama untuk versi tanpa dan dengan SMOTE
KONFIGURASI_LR = {
    "penalty": "l2",
    "C": 1.0,
    "solver": "lbfgs",
    "max_iter": 1000,
    "random_state": 42,
}
KONFIGURASI_RF = {
    "criterion": "gini",
    "n_estimators": 100,
    "max_depth": None,
    "max_features": "sqrt",
    "bootstrap": True,
    "random_state": 42,
}

nama_skenario = {
    "S1": "S1 - Logistic Regression tanpa SMOTE",
    "S2": "S2 - Logistic Regression dengan SMOTE",
    "S3": "S3 - Random Forest tanpa SMOTE",
    "S4": "S4 - Random Forest dengan SMOTE",
}


# Label prediksi dibuat dari predict_proba dengan p >= 0,5, karena predict()
# memakai p > 0,5 sedangkan probabilitas Random Forest bisa tepat 0,5
def hitung_metrik(y_true, y_prob):
    y_true = np.asarray(y_true)
    y_pred = (y_prob >= AMBANG).astype(int)

    tp = int(np.sum((y_true == 1) & (y_pred == 1)))
    tn = int(np.sum((y_true == 0) & (y_pred == 0)))
    fp = int(np.sum((y_true == 0) & (y_pred == 1)))
    fn = int(np.sum((y_true == 1) & (y_pred == 0)))

    accuracy = (tp + tn) / (tp + tn + fp + fn)
    precision = tp / (tp + fp) if tp + fp > 0 else 0.0
    recall = tp / (tp + fn)
    f1 = 2 * precision * recall / (precision + recall) if precision + recall > 0 else 0.0

    # AUC dengan aturan trapesium
    fpr, tpr, _ = roc_curve(y_true, y_prob)
    auc = 0.0
    for i in range(1, len(fpr)):
        lebar = fpr[i] - fpr[i - 1]
        tinggi_rata = (tpr[i] + tpr[i - 1]) / 2
        auc += lebar * tinggi_rata

    return {
        "TP": tp, "TN": tn, "FP": fp, "FN": fn,
        "accuracy": accuracy, "precision": precision, "recall": recall,
        "f1": f1, "roc_auc": float(auc), "fpr": fpr, "tpr": tpr,
    }


# diagram batang horizontal, nilai terbesar di atas
def gambar_batang(nilai, warna, judul, label_x, path, garis_nol=False):
    fig, ax = plt.subplots(figsize=(8, 7))
    posisi = np.arange(len(nilai))
    ax.barh(posisi, nilai.values, color=warna, height=0.7)
    ax.set_yticks(posisi)
    ax.set_yticklabels(nilai.index, fontsize=9)
    ax.invert_yaxis()
    rentang = nilai.abs().max()
    for i, v in enumerate(nilai.values):
        geser = rentang * 0.01 if v >= 0 else -rentang * 0.01
        ax.text(v + geser, i, f"{v:.3f}", va="center", ha="left" if v >= 0 else "right",
                fontsize=8, color="#191919")
    if garis_nol:
        ax.axvline(0, color="#666666", linewidth=1)
        ax.set_xlim(-rentang * 1.25, rentang * 1.25)
    else:
        ax.set_xlim(0, rentang * 1.18)
    ax.set_xlabel(label_x)
    ax.set_title(judul, color="#191919")
    ax.grid(color="#e5e5e5", linewidth=0.8)
    ax.set_axisbelow(True)
    for sisi in ["top", "right"]:
        ax.spines[sisi].set_visible(False)
    for sisi in ["left", "bottom"]:
        ax.spines[sisi].set_color("#bbbbbb")
    ax.tick_params(colors="#191919")
    ax.grid(axis="y", visible=False)
    fig.tight_layout()
    fig.savefig(path, dpi=150)
    plt.close(fig)


# Load data

X_train = pd.read_csv(DATA_DIR / "X_train_processed.csv")
y_train = pd.read_csv(DATA_DIR / "y_train_processed.csv")["churn"]
X_train_smote = pd.read_csv(DATA_DIR / "X_train_smote.csv")
y_train_smote = pd.read_csv(DATA_DIR / "y_train_smote.csv")["churn"]
X_test = pd.read_csv(DATA_DIR / "X_test_processed.csv")
y_test = pd.read_csv(DATA_DIR / "y_test_processed.csv")["churn"]

tabel_distribusi = pd.DataFrame({
    "Data": ["Data latih tanpa SMOTE (S1, S3)", "Data latih dengan SMOTE (S2, S4)", "Data uji (semua skenario)"],
    "Kelas 0 (tidak churn)": [int((y == 0).sum()) for y in [y_train, y_train_smote, y_test]],
    "Kelas 1 (churn)": [int((y == 1).sum()) for y in [y_train, y_train_smote, y_test]],
    "Total": [len(y) for y in [y_train, y_train_smote, y_test]],
})
print("Distribusi kelas data")
print(tabel_distribusi.to_string(index=False))


# Pelatihan model

model_s1 = LogisticRegression(**KONFIGURASI_LR)
model_s2 = LogisticRegression(**KONFIGURASI_LR)
model_s3 = RandomForestClassifier(**KONFIGURASI_RF)
model_s4 = RandomForestClassifier(**KONFIGURASI_RF)

waktu_latih = {}

mulai = time.perf_counter()
model_s1.fit(X_train, y_train)
waktu_latih["S1"] = time.perf_counter() - mulai

mulai = time.perf_counter()
model_s2.fit(X_train_smote, y_train_smote)
waktu_latih["S2"] = time.perf_counter() - mulai

mulai = time.perf_counter()
model_s3.fit(X_train, y_train)
waktu_latih["S3"] = time.perf_counter() - mulai

mulai = time.perf_counter()
model_s4.fit(X_train_smote, y_train_smote)
waktu_latih["S4"] = time.perf_counter() - mulai

print("\nWaktu latih:")
for kode, detik in waktu_latih.items():
    print(f"  {nama_skenario[kode]}: {detik:.3f} detik")


# Evaluasi pada data uji dan data latih asli

model = {"S1": model_s1, "S2": model_s2, "S3": model_s3, "S4": model_s4}

hasil_uji = {}
hasil_latih = {}
print("\nCek AUC manual dengan roc_auc_score:")
for kode, m in model.items():
    # kolom ke-1 predict_proba = probabilitas churn
    hasil_uji[kode] = hitung_metrik(y_test, m.predict_proba(X_test)[:, 1])
    hasil_latih[kode] = hitung_metrik(y_train, m.predict_proba(X_train)[:, 1])
    print(f"  {kode}: {hasil_uji[kode]['roc_auc']:.3f} vs "
          f"{roc_auc_score(y_test, m.predict_proba(X_test)[:, 1]):.3f}")

tabel_confusion = pd.DataFrame({
    "Skenario": [nama_skenario[k] for k in model],
    "TP": [hasil_uji[k]["TP"] for k in model],
    "FN": [hasil_uji[k]["FN"] for k in model],
    "FP": [hasil_uji[k]["FP"] for k in model],
    "TN": [hasil_uji[k]["TN"] for k in model],
})

tabel_metrik = pd.DataFrame({
    "Skenario": list(model),
    "Algoritma": ["Logistic Regression", "Logistic Regression", "Random Forest", "Random Forest"],
    "SMOTE": ["Tidak", "Ya", "Tidak", "Ya"],
    "Accuracy": [round(hasil_uji[k]["accuracy"], 3) for k in model],
    "Precision": [round(hasil_uji[k]["precision"], 3) for k in model],
    "Recall": [round(hasil_uji[k]["recall"], 3) for k in model],
    "F1-score": [round(hasil_uji[k]["f1"], 3) for k in model],
    "ROC-AUC": [round(hasil_uji[k]["roc_auc"], 3) for k in model],
})


# Kurva ROC (garis putus-putus = dengan SMOTE)

warna_skenario = {"S1": "#257de0", "S2": "#00b894", "S3": "#f47230", "S4": "#6a4ce2"}

fig, ax = plt.subplots(figsize=(7, 6))
ax.plot([0, 1], [0, 1], color="#999999", linestyle=":", linewidth=1.5,
        label="Tebakan acak (AUC = 0.500)")
for kode in model:
    h = hasil_uji[kode]
    ax.plot(h["fpr"], h["tpr"], color=warna_skenario[kode],
            linestyle="--" if kode in ("S2", "S4") else "-", linewidth=2,
            label=f"{nama_skenario[kode]} (AUC = {h['roc_auc']:.3f})")
ax.set_xlim(0, 1)
ax.set_ylim(0, 1.01)
ax.set_xlabel("False Positive Rate (FPR)")
ax.set_ylabel("True Positive Rate (TPR)")
ax.set_title("Kurva ROC Keempat Skenario pada Data Uji", color="#191919")
ax.grid(color="#e5e5e5", linewidth=0.8)
ax.set_axisbelow(True)
for sisi in ["top", "right"]:
    ax.spines[sisi].set_visible(False)
for sisi in ["left", "bottom"]:
    ax.spines[sisi].set_color("#bbbbbb")
ax.tick_params(colors="#191919")
ax.legend(loc="lower right", fontsize=8.5, frameon=False)
fig.tight_layout()
fig.savefig(HASIL_DIR / "kurva_roc.png", dpi=150)
plt.close(fig)


# Pengaruh SMOTE (S2 - S1 dan S4 - S3, dari nilai yang sudah dibulatkan)

metrik = tabel_metrik.set_index("Skenario")
kolom = ["Precision", "Recall", "F1-score", "ROC-AUC"]

selisih_lr = (metrik.loc["S2", kolom] - metrik.loc["S1", kolom]).round(3)
selisih_rf = (metrik.loc["S4", kolom] - metrik.loc["S3", kolom]).round(3)

tabel_smote = pd.DataFrame(
    [["Logistic Regression", "S2 - S1", *selisih_lr], ["Random Forest", "S4 - S3", *selisih_rf]],
    columns=["Algoritma", "Perbandingan", "Selisih precision", "Selisih recall",
             "Selisih F1-score", "Selisih ROC-AUC"],
)


# Pemeriksaan overfitting
# F1 latih dihitung di data latih asli (tanpa SMOTE) untuk semua skenario

f1_latih = [round(hasil_latih[k]["f1"], 3) for k in model]
f1_uji = [round(hasil_uji[k]["f1"], 3) for k in model]
selisih = [round(a - b, 3) for a, b in zip(f1_latih, f1_uji)]

tabel_overfit = pd.DataFrame({
    "Skenario": [nama_skenario[k] for k in model],
    "F1-score data latih": f1_latih,
    "F1-score data uji": f1_uji,
    "Selisih": selisih,
    "Indikasi overfitting": ["Ya" if s > BATAS_OVERFIT else "Tidak" for s in selisih],
})


# Kelayakan: ROC-AUC > 0,5 dan F1 di atas model yang menebak semua nasabah churn

n_churn = int((y_test == 1).sum())
precision_b = n_churn / len(y_test)
recall_b = 1.0
f1_pembanding = 2 * precision_b * recall_b / (precision_b + recall_b)

metrik["Layak"] = (metrik["ROC-AUC"] > 0.5) & (metrik["F1-score"] > round(f1_pembanding, 3))


# Model terbaik: F1, lalu recall, lalu ROC-AUC
# urutan awal S1-S4 sudah LR dulu lalu RF, dan tanpa SMOTE dulu,
# jadi kalau ada nilai yang sama urutan itu yang dipakai

layak = metrik[metrik["Layak"]].sort_values(["F1-score", "Recall", "ROC-AUC"], ascending=False)
terbaik = layak.index[0]

alasan = []
for kode in metrik[metrik["Layak"]].index:
    if kode == terbaik:
        continue
    for kol, label in [("F1-score", "F1-score"), ("Recall", "recall"), ("ROC-AUC", "ROC-AUC")]:
        a = metrik.loc[terbaik, kol]
        b = metrik.loc[kode, kol]
        if a != b:
            alasan.append(f"unggul atas {kode} pada {label} ({a:.3f} vs {b:.3f})")
            break


# Feature importance Random Forest dan koefisien Logistic Regression

fitur = list(X_train.columns)
rf_terbaik = layak[layak["Algoritma"] == "Random Forest"].index[0]
lr_terbaik = layak[layak["Algoritma"] == "Logistic Regression"].index[0]

importance = pd.Series(model[rf_terbaik].feature_importances_, index=fitur).sort_values(ascending=False)
tabel_importance = pd.DataFrame({"Fitur": importance.index, "Importance (MDI)": importance.values})
gambar_batang(importance, "#257de0",
              f"Feature Importance Random Forest\n{nama_skenario[rf_terbaik]}",
              "Mean Decrease in Impurity (ternormalisasi)",
              HASIL_DIR / "feature_importance_rf.png")

# fitur numerik sudah distandardisasi, jadi odds ratio dibaca per 1 simpangan baku
beta = pd.Series(model[lr_terbaik].coef_[0], index=fitur)
beta = beta[beta.abs().sort_values(ascending=False).index]
tabel_koef = pd.DataFrame({
    "Fitur": beta.index,
    "Koefisien (beta)": beta.values,
    "Odds ratio (e^beta)": np.exp(beta.values),
})
warna_koef = ["#ec4647" if b > 0 else "#257de0" for b in beta.values]
gambar_batang(beta, warna_koef,
              f"Koefisien Logistic Regression\n{nama_skenario[lr_terbaik]}\n"
              "(merah = menaikkan peluang churn, biru = menurunkan)",
              "Koefisien beta (log-odds per kenaikan 1 simpangan baku)",
              HASIL_DIR / "koefisien_lr.png", garis_nol=True)


# Simpan hasil

tabel_simpan = {
    "tabel_3_16_distribusi.csv": tabel_distribusi,
    "tabel_3_17_confusion_matrix.csv": tabel_confusion,
    "tabel_3_18_metrik.csv": tabel_metrik,
    "tabel_3_19_pengaruh_smote.csv": tabel_smote,
    "tabel_3_20_overfitting.csv": tabel_overfit,
    "feature_importance_rf.csv": tabel_importance,
    "koefisien_lr.csv": tabel_koef,
}
for nama_file, tabel in tabel_simpan.items():
    tabel.to_csv(HASIL_DIR / nama_file, index=False, float_format="%.3f")

with open(HASIL_DIR / "model_terbaik.pkl", "wb") as f:
    pickle.dump(model[terbaik], f)

pakai_rf = terbaik in ("S3", "S4")
info = {
    "skenario": terbaik,
    "algoritma": "Random Forest" if pakai_rf else "Logistic Regression",
    "smote": terbaik in ("S2", "S4"),
    "konfigurasi": KONFIGURASI_RF if pakai_rf else KONFIGURASI_LR,
    "ambang": AMBANG,
    "aturan_prediksi": "churn jika predict_proba kelas 1 >= 0.5",
    "fitur": fitur,
    "metrik_data_uji": {k: round(hasil_uji[terbaik][k], 3)
                        for k in ["accuracy", "precision", "recall", "f1", "roc_auc"]},
    "confusion_matrix_data_uji": {k: hasil_uji[terbaik][k] for k in ["TP", "FN", "FP", "TN"]},
    "f1_data_latih": round(hasil_latih[terbaik]["f1"], 3),
    "waktu_latih_detik": round(waktu_latih[terbaik], 3),
    "alasan": alasan,
}
with open(HASIL_DIR / "model_terbaik.json", "w", encoding="utf-8") as f:
    json.dump(info, f, indent=2, ensure_ascii=False)


# Ringkasan

pd.set_option("display.width", 200)
pd.set_option("display.float_format", "{:.3f}".format)

print("\nConfusion matrix data uji")
print(tabel_confusion.to_string(index=False))
print("\nMetrik evaluasi data uji (kelas churn)")
print(tabel_metrik.to_string(index=False))
print("\nPengaruh SMOTE")
print(tabel_smote.to_string(index=False))
print("\nPemeriksaan overfitting (batas selisih 0.10)")
print(tabel_overfit.to_string(index=False))

print(f"\nModel pembanding semua churn: precision = {precision_b:.3f}, recall = {recall_b:.3f}, "
      f"F1 = {f1_pembanding:.3f}")
print("Skenario layak:", ", ".join(layak.index))
print(f"\nModel terbaik: {nama_skenario[terbaik]}")
for a in alasan:
    print(f"  {a}")
print(f"Grafik koefisien LR dari {lr_terbaik}, feature importance RF dari {rf_terbaik}")
print(f"\nSemua hasil tersimpan di {HASIL_DIR}")
