"""Konstanta bersama untuk seluruh tahap (sama dengan sel konfigurasi di notebook)."""

SEED = 42
THRESHOLD = 0.5
K_FOLD = 5
TEST_SIZE = 0.20

KOLOM_UANG = ['current_balance', 'previous_month_end_balance', 'average_monthly_balance_prevQ',
              'average_monthly_balance_prevQ2', 'current_month_credit', 'previous_month_credit',
              'current_month_debit', 'previous_month_debit', 'current_month_balance',
              'previous_month_balance']

KOLOM_DATASET = ['customer_id', 'vintage', 'age', 'gender', 'dependents', 'occupation', 'city',
                 'customer_nw_category', 'branch_code'] + KOLOM_UANG + ['churn', 'last_transaction']

# 17 input mentah yang dipakai model saat prediksi, ditambah city (menjadi fitur pada preprocessing)
INPUT_MENTAH = ['vintage', 'age', 'gender', 'dependents', 'occupation', 'city', 'customer_nw_category',
                'current_balance', 'previous_month_end_balance', 'average_monthly_balance_prevQ',
                'average_monthly_balance_prevQ2', 'current_month_credit', 'previous_month_credit',
                'current_month_debit', 'previous_month_debit', 'current_month_balance',
                'previous_month_balance', 'last_transaction']

SKENARIO = {'S1': ('LR', False), 'S2': ('LR', True), 'S3': ('RF', False), 'S4': ('RF', True)}
NAMA = {'S1': 'Logistic Regression', 'S2': 'Logistic Regression + SMOTE',
        'S3': 'Random Forest', 'S4': 'Random Forest + SMOTE'}

# Ruang pencarian bawaan. Pada sistem, nilai-nilai ini diisi dari halaman Model Training.
N_ITER = 20
RUANG_PENCARIAN = {
    'lr': {'c_min': 1e-3, 'c_max': 1e2, 'max_iter': 100},
    'rf': {'n_estimators': [50, 100, 150],
           'max_depth': [None, 10, 15, 20, 30],
           'min_samples_leaf': [3, 20],
           'max_features': ['sqrt', 'log2', 0.3]},
}
