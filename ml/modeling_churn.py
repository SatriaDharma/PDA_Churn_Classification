"""
Pelatihan dan evaluasi model churn: Logistic Regression dan Random Forest,
masing-masing tanpa dan dengan SMOTE (S1 sampai S4).

Jalankan preprocessing_churn.py lebih dulu. Hasil evaluasi, grafik, dan model
terbaik disimpan ke folder Dataset/hasil.
"""

import json
import pickle
import time
from pathlib import Path

import matplotlib
matplotlib.use("Agg")  # simpan grafik ke file tanpa membuka jendela
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import roc_auc_score, roc_curve

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "Dataset"
HASIL_DIR = DATA_DIR / "hasil"

AMBANG = 0.5            # churn jika p >= 0,5
BATAS_OVERFIT = 0.10    # batas selisih F1 latih dan F1 uji
DESIMAL = 3

# Konfigurasi tetap tanpa tuning, sama untuk versi tanpa dan dengan SMOTE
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

SKENARIO = [
    {"kode": "S1", "algoritma": "Logistic Regression", "smote": False},
    {"kode": "S2", "algoritma": "Logistic Regression", "smote": True},
    {"kode": "S3", "algoritma": "Random Forest", "smote": False},
    {"kode": "S4", "algoritma": "Random Forest", "smote": True},
]

WARNA_SKENARIO = {"S1": "#257de0", "S2": "#00b894", "S3": "#f47230", "S4": "#6a4ce2"}
WARNA_POSITIF = "#ec4647"
WARNA_NEGATIF = "#257de0"
WARNA_TEKS = "#191919"
WARNA_GRID = "#e5e5e5"


# Fungsi evaluasi

def muat_data(nama):
    X = pd.read_csv(DATA_DIR / f"X_{nama}.csv")
    y = pd.read_csv(DATA_DIR / f"y_{nama}.csv")["churn"]
    return X, y


def bagi_aman(pembilang, penyebut):
    # misalnya precision saat model tidak pernah memprediksi churn
    if penyebut == 0:
        return 0.0
    return pembilang / penyebut


def hitung_confusion(y_true, y_pred):
    """TP, TN, FP, FN dengan churn (1) sebagai kelas positif."""
    y_true = np.asarray(y_true)
    y_pred = np.asarray(y_pred)
    tp = int(np.sum((y_true == 1) & (y_pred == 1)))
    tn = int(np.sum((y_true == 0) & (y_pred == 0)))
    fp = int(np.sum((y_true == 0) & (y_pred == 1)))
    fn = int(np.sum((y_true == 1) & (y_pred == 0)))
    return tp, tn, fp, fn


def auc_trapesium(fpr, tpr):
    """Luas di bawah kurva ROC dengan aturan trapesium."""
    luas = 0.0
    for i in range(1, len(fpr)):
        lebar = fpr[i] - fpr[i - 1]
        tinggi_rata = (tpr[i] + tpr[i - 1]) / 2
        luas += lebar * tinggi_rata
    return luas


def hitung_metrik(y_true, y_prob):
    """Confusion matrix, metrik kelas churn, dan ROC-AUC dari probabilitas churn."""
    # Label dibuat sendiri karena model.predict() memakai p > 0,5,
    # sedangkan probabilitas Random Forest bisa tepat 0,5.
    y_pred = (y_prob >= AMBANG).astype(int)
    tp, tn, fp, fn = hitung_confusion(y_true, y_pred)

    accuracy = bagi_aman(tp + tn, tp + tn + fp + fn)
    precision = bagi_aman(tp, tp + fp)
    recall = bagi_aman(tp, tp + fn)
    f1 = bagi_aman(2 * precision * recall, precision + recall)

    fpr, tpr, _ = roc_curve(y_true, y_prob)
    auc = auc_trapesium(fpr, tpr)
    auc_sklearn = roc_auc_score(y_true, y_prob)
    if not np.isclose(auc, auc_sklearn):
        raise ValueError(f"AUC manual {auc} berbeda dengan roc_auc_score {auc_sklearn}")

    return {
        "TP": tp, "TN": tn, "FP": fp, "FN": fn,
        "accuracy": accuracy, "precision": precision, "recall": recall,
        "f1": f1, "roc_auc": auc,
        "fpr": fpr, "tpr": tpr,
    }


def buat_model(algoritma):
    if algoritma == "Logistic Regression":
        return LogisticRegression(**KONFIGURASI_LR)
    return RandomForestClassifier(**KONFIGURASI_RF)


def prob_churn(model, X):
    kolom_churn = list(model.classes_).index(1)
    return model.predict_proba(X)[:, kolom_churn]


def nama_lengkap(sk):
    teks_smote = "dengan SMOTE" if sk["smote"] else "tanpa SMOTE"
    return f"{sk['kode']} - {sk['algoritma']} {teks_smote}"


# Penentuan model terbaik

def r3(nilai):
    return round(float(nilai), DESIMAL)


def kunci_urutan(sk):
    # Urutan: F1, recall, ROC-AUC, lalu LR sebelum RF, lalu tanpa SMOTE sebelum dengan SMOTE.
    # Metrik diberi tanda minus supaya nilai terbesar berada di urutan pertama.
    m = sk["uji"]
    prioritas_algoritma = 0 if sk["algoritma"] == "Logistic Regression" else 1
    prioritas_smote = 1 if sk["smote"] else 0
    return (-r3(m["f1"]), -r3(m["recall"]), -r3(m["roc_auc"]), prioritas_algoritma, prioritas_smote)


def pilih_terbaik(daftar):
    return sorted(daftar, key=kunci_urutan)[0]


def terbaik_per_algoritma(daftar, algoritma):
    """Skenario terbaik untuk satu algoritma, dipakai untuk grafik interpretasi."""
    kandidat = [sk for sk in daftar if sk["algoritma"] == algoritma]
    kandidat_layak = [sk for sk in kandidat if sk["layak"]]
    if kandidat_layak:
        return pilih_terbaik(kandidat_layak)
    return pilih_terbaik(kandidat)


def jelaskan_alasan(terbaik, pesaing):
    kriteria = [("F1-score", "f1"), ("recall", "recall"), ("ROC-AUC", "roc_auc")]
    for label, kunci in kriteria:
        a = r3(terbaik["uji"][kunci])
        b = r3(pesaing["uji"][kunci])
        if a != b:
            return f"unggul atas {pesaing['kode']} pada {label} ({a:.3f} vs {b:.3f})"
    if terbaik["algoritma"] != pesaing["algoritma"]:
        return f"seri dengan {pesaing['kode']} pada ketiga metrik, Logistic Regression didahulukan"
    return f"seri dengan {pesaing['kode']} pada ketiga metrik, skenario tanpa SMOTE didahulukan"


# Grafik

def rapikan_sumbu(ax):
    ax.grid(color=WARNA_GRID, linewidth=0.8)
    ax.set_axisbelow(True)
    for sisi in ["top", "right"]:
        ax.spines[sisi].set_visible(False)
    for sisi in ["left", "bottom"]:
        ax.spines[sisi].set_color("#bbbbbb")
    ax.tick_params(colors=WARNA_TEKS)


def gambar_roc(daftar_skenario, path):
    fig, ax = plt.subplots(figsize=(7, 6))
    ax.plot([0, 1], [0, 1], color="#999999", linestyle=":", linewidth=1.5,
            label="Tebakan acak (AUC = 0.500)")
    for sk in daftar_skenario:
        m = sk["uji"]
        ax.plot(m["fpr"], m["tpr"], color=WARNA_SKENARIO[sk["kode"]],
                linestyle="--" if sk["smote"] else "-", linewidth=2,
                label=f"{nama_lengkap(sk)} (AUC = {m['roc_auc']:.3f})")
    ax.set_xlim(0, 1)
    ax.set_ylim(0, 1.01)
    ax.set_xlabel("False Positive Rate (FPR)")
    ax.set_ylabel("True Positive Rate (TPR)")
    ax.set_title("Kurva ROC Keempat Skenario pada Data Uji", color=WARNA_TEKS)
    rapikan_sumbu(ax)
    ax.legend(loc="lower right", fontsize=8.5, frameon=False)
    fig.tight_layout()
    fig.savefig(path, dpi=150)
    plt.close(fig)


def gambar_batang(nilai, warna, judul, label_x, path, garis_nol=False):
    """Diagram batang horizontal, nilai terbesar di atas."""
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
                fontsize=8, color=WARNA_TEKS)
    if garis_nol:
        ax.axvline(0, color="#666666", linewidth=1)
        ax.set_xlim(-rentang * 1.25, rentang * 1.25)
    else:
        ax.set_xlim(0, rentang * 1.18)
    ax.set_xlabel(label_x)
    ax.set_title(judul, color=WARNA_TEKS)
    rapikan_sumbu(ax)
    ax.grid(axis="y", visible=False)
    fig.tight_layout()
    fig.savefig(path, dpi=150)
    plt.close(fig)


def simpan_csv(df, nama):
    df.to_csv(HASIL_DIR / nama, index=False, float_format="%.3f")


# Load data dan distribusi kelas

HASIL_DIR.mkdir(exist_ok=True)

X_train, y_train = muat_data("train_processed")
X_train_smote, y_train_smote = muat_data("train_smote")
X_test, y_test = muat_data("test_processed")

if list(X_train_smote.columns) != list(X_train.columns) or list(X_test.columns) != list(X_train.columns):
    raise ValueError("Kolom data latih, data latih SMOTE, dan data uji tidak sama")

baris_distribusi = []
for nama, y in [
    ("Data latih tanpa SMOTE (S1, S3)", y_train),
    ("Data latih dengan SMOTE (S2, S4)", y_train_smote),
    ("Data uji (semua skenario)", y_test),
]:
    baris_distribusi.append({
        "Data": nama,
        "Kelas 0 (tidak churn)": int((y == 0).sum()),
        "Kelas 1 (churn)": int((y == 1).sum()),
        "Total": int(len(y)),
    })
tabel_3_16 = pd.DataFrame(baris_distribusi)
print("Tabel 3.16 Distribusi kelas data")
print(tabel_3_16.to_string(index=False))


# Pelatihan

data_latih = {False: (X_train, y_train), True: (X_train_smote, y_train_smote)}

print("\nPelatihan model:")
for sk in SKENARIO:
    X_fit, y_fit = data_latih[sk["smote"]]
    model = buat_model(sk["algoritma"])

    mulai = time.perf_counter()
    model.fit(X_fit, y_fit)
    sk["waktu_latih_detik"] = time.perf_counter() - mulai
    sk["model"] = model
    print(f"  {nama_lengkap(sk):45s} {len(X_fit):6d} baris  {sk['waktu_latih_detik']:.3f} detik")


# Evaluasi

for sk in SKENARIO:
    sk["uji"] = hitung_metrik(y_test, prob_churn(sk["model"], X_test))
    # F1 data latih dihitung di data latih asli untuk semua skenario,
    # supaya distribusi kelasnya sama dengan data uji
    sk["latih"] = hitung_metrik(y_train, prob_churn(sk["model"], X_train))

    m = sk["uji"]
    if m["TP"] + m["FN"] != int((y_test == 1).sum()) or m["TN"] + m["FP"] != int((y_test == 0).sum()):
        raise ValueError(f"Confusion matrix {sk['kode']} tidak cocok dengan jumlah kelas data uji")


# Syarat kelayakan: ROC-AUC > 0,5 dan F1 di atas model yang menebak semua nasabah churn

pembanding = hitung_confusion(y_test, np.ones(len(y_test), dtype=int))
tp_b, tn_b, fp_b, fn_b = pembanding
precision_b = bagi_aman(tp_b, tp_b + fp_b)
recall_b = bagi_aman(tp_b, tp_b + fn_b)
f1_pembanding = bagi_aman(2 * precision_b * recall_b, precision_b + recall_b)

for sk in SKENARIO:
    syarat_auc = r3(sk["uji"]["roc_auc"]) > 0.5
    syarat_f1 = r3(sk["uji"]["f1"]) > r3(f1_pembanding)
    sk["layak"] = syarat_auc and syarat_f1
    sk["syarat_auc"] = syarat_auc
    sk["syarat_f1"] = syarat_f1


# Model terbaik

skenario_layak = [sk for sk in SKENARIO if sk["layak"]]
alasan_terbaik = []
if skenario_layak:
    terbaik = pilih_terbaik(skenario_layak)
    for pesaing in skenario_layak:
        if pesaing is not terbaik:
            alasan_terbaik.append(jelaskan_alasan(terbaik, pesaing))
else:
    terbaik = None


# Simpan tabel hasil

tabel_3_17 = pd.DataFrame([
    {"Skenario": nama_lengkap(sk), "TP": sk["uji"]["TP"], "FN": sk["uji"]["FN"],
     "FP": sk["uji"]["FP"], "TN": sk["uji"]["TN"]}
    for sk in SKENARIO
])

tabel_3_18 = pd.DataFrame([
    {"Skenario": sk["kode"], "Algoritma": sk["algoritma"], "SMOTE": "Ya" if sk["smote"] else "Tidak",
     "Accuracy": r3(sk["uji"]["accuracy"]), "Precision": r3(sk["uji"]["precision"]),
     "Recall": r3(sk["uji"]["recall"]), "F1-score": r3(sk["uji"]["f1"]),
     "ROC-AUC": r3(sk["uji"]["roc_auc"])}
    for sk in SKENARIO
])

# Pengaruh SMOTE = nilai dengan SMOTE dikurangi tanpa SMOTE,
# dihitung dari nilai yang sudah dibulatkan agar sama dengan tabel metrik
baris_smote = []
for algoritma, tanpa, dengan in [("Logistic Regression", 0, 1), ("Random Forest", 2, 3)]:
    a = SKENARIO[tanpa]["uji"]
    b = SKENARIO[dengan]["uji"]
    baris_smote.append({
        "Algoritma": algoritma,
        "Perbandingan": f"{SKENARIO[dengan]['kode']} - {SKENARIO[tanpa]['kode']}",
        "Selisih precision": r3(r3(b["precision"]) - r3(a["precision"])),
        "Selisih recall": r3(r3(b["recall"]) - r3(a["recall"])),
        "Selisih F1-score": r3(r3(b["f1"]) - r3(a["f1"])),
        "Selisih ROC-AUC": r3(r3(b["roc_auc"]) - r3(a["roc_auc"])),
    })
tabel_3_19 = pd.DataFrame(baris_smote)

baris_overfit = []
for sk in SKENARIO:
    f1_latih = r3(sk["latih"]["f1"])
    f1_uji = r3(sk["uji"]["f1"])
    selisih = r3(f1_latih - f1_uji)
    sk["overfitting"] = selisih > BATAS_OVERFIT
    baris_overfit.append({
        "Skenario": nama_lengkap(sk),
        "F1-score data latih": f1_latih,
        "F1-score data uji": f1_uji,
        "Selisih": selisih,
        "Indikasi overfitting": "Ya" if sk["overfitting"] else "Tidak",
    })
tabel_3_20 = pd.DataFrame(baris_overfit)

simpan_csv(tabel_3_16, "tabel_3_16_distribusi.csv")
simpan_csv(tabel_3_17, "tabel_3_17_confusion_matrix.csv")
simpan_csv(tabel_3_18, "tabel_3_18_metrik.csv")
simpan_csv(tabel_3_19, "tabel_3_19_pengaruh_smote.csv")
simpan_csv(tabel_3_20, "tabel_3_20_overfitting.csv")


# Grafik ROC, feature importance, dan koefisien

gambar_roc(SKENARIO, HASIL_DIR / "kurva_roc.png")

fitur = list(X_train.columns)

rf_terbaik = terbaik_per_algoritma(SKENARIO, "Random Forest")
importance = pd.Series(rf_terbaik["model"].feature_importances_, index=fitur).sort_values(ascending=False)
pd.DataFrame({"Fitur": importance.index, "Importance (MDI)": importance.values}).to_csv(
    HASIL_DIR / "feature_importance_rf.csv", index=False, float_format="%.3f")
gambar_batang(importance, "#257de0",
              f"Feature Importance Random Forest\n{nama_lengkap(rf_terbaik)}",
              "Mean Decrease in Impurity (ternormalisasi)",
              HASIL_DIR / "feature_importance_rf.png")

lr_terbaik = terbaik_per_algoritma(SKENARIO, "Logistic Regression")
# Fitur numerik sudah distandarisasi, jadi odds ratio dibaca per kenaikan
# satu simpangan baku. Fitur dummy dibaca terhadap kategori acuannya.
beta = pd.Series(lr_terbaik["model"].coef_[0], index=fitur)
urutan = beta.abs().sort_values(ascending=False).index
beta = beta[urutan]
tabel_koef = pd.DataFrame({
    "Fitur": beta.index,
    "Koefisien (beta)": beta.values,
    "Odds ratio (e^beta)": np.exp(beta.values),
})
tabel_koef.to_csv(HASIL_DIR / "koefisien_lr.csv", index=False, float_format="%.3f")
warna_koef = [WARNA_POSITIF if b > 0 else WARNA_NEGATIF for b in beta.values]
gambar_batang(beta, warna_koef,
              f"Koefisien Logistic Regression\n{nama_lengkap(lr_terbaik)}\n"
              "(merah = menaikkan peluang churn, biru = menurunkan)",
              "Koefisien beta (log-odds per kenaikan 1 simpangan baku)",
              HASIL_DIR / "koefisien_lr.png", garis_nol=True)


# Simpan model terbaik

if terbaik is not None:
    with open(HASIL_DIR / "model_terbaik.pkl", "wb") as f:
        pickle.dump(terbaik["model"], f)

    konfigurasi = KONFIGURASI_LR if terbaik["algoritma"] == "Logistic Regression" else KONFIGURASI_RF
    info = {
        "skenario": terbaik["kode"],
        "algoritma": terbaik["algoritma"],
        "smote": terbaik["smote"],
        "konfigurasi": konfigurasi,
        "ambang": AMBANG,
        "aturan_prediksi": "churn jika predict_proba kelas 1 >= 0.5",
        "fitur": fitur,
        "metrik_data_uji": {k: r3(terbaik["uji"][k])
                            for k in ["accuracy", "precision", "recall", "f1", "roc_auc"]},
        "confusion_matrix_data_uji": {k: terbaik["uji"][k] for k in ["TP", "FN", "FP", "TN"]},
        "f1_data_latih": r3(terbaik["latih"]["f1"]),
        "waktu_latih_detik": r3(terbaik["waktu_latih_detik"]),
        "alasan": alasan_terbaik,
    }
    with open(HASIL_DIR / "model_terbaik.json", "w", encoding="utf-8") as f:
        json.dump(info, f, indent=2, ensure_ascii=False)


# Ringkasan

pd.set_option("display.width", 200)
pd.set_option("display.float_format", "{:.3f}".format)

print("\nTabel 3.17 Confusion matrix data uji")
print(tabel_3_17.to_string(index=False))
print("\nTabel 3.18 Metrik evaluasi data uji (kelas churn)")
print(tabel_3_18.to_string(index=False))
print("\nTabel 3.19 Pengaruh SMOTE")
print(tabel_3_19.to_string(index=False))
print("\nTabel 3.20 Pemeriksaan overfitting (batas selisih 0.10)")
print(tabel_3_20.to_string(index=False))

print(f"\nModel pembanding semua churn: precision = {precision_b:.3f}, recall = {recall_b:.3f}, "
      f"F1 = {f1_pembanding:.3f}")
print("Syarat kelayakan (ROC-AUC > 0.5 dan F1 > F1 pembanding):")
for sk in SKENARIO:
    print(f"  {sk['kode']}: ROC-AUC {'ya' if sk['syarat_auc'] else 'tidak'}, "
          f"F1 {'ya' if sk['syarat_f1'] else 'tidak'} -> {'layak' if sk['layak'] else 'tidak layak'}")

if terbaik is None:
    print("\nTidak ada skenario yang memenuhi syarat kelayakan. Belum ada model yang layak dipakai sistem.")
else:
    print(f"\nModel terbaik: {nama_lengkap(terbaik)}")
    for alasan in alasan_terbaik:
        print(f"  {alasan}")
print(f"Grafik koefisien LR dari {lr_terbaik['kode']}, grafik feature importance RF dari {rf_terbaik['kode']}")
print(f"\nSemua hasil tersimpan di {HASIL_DIR}")
