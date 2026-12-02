import json, pickle, random, sys, datetime
import numpy as np, pandas as pd
out = sys.argv[1]
A = __import__('os').path.join(__import__('os').path.dirname(__file__), '..', 'storage', 'app', 'artefak') + '/'
meta = json.load(open(A + 'notebook_meta.json'))
scaler = pickle.load(open(A + 'scaler.pkl', 'rb'))
model = pickle.load(open(A + 'model_terbaik.pkl', 'rb'))
rng = random.Random(7)
OCC = ['company','retired','salaried','self_employed','student']
MONEY = ['current_balance','previous_month_end_balance','average_monthly_balance_prevQ','average_monthly_balance_prevQ2','current_month_credit','previous_month_credit','current_month_debit','previous_month_debit','current_month_balance','previous_month_balance']
rows = list(meta['sample'])  # 10 data uji asli
for s in rows: s.pop('p_ref', None); s.pop('churn', None)
for i in range(2000):
    r = {'customer_id': f'X{i}', 'vintage': rng.randint(0, 3000), 'age': rng.randint(1, 100),
         'gender': rng.choice(['Male','Female',None]), 'dependents': rng.choice([None,0,0,1,2,3,7]),
         'occupation': rng.choice(OCC+[None]), 'city': rng.choice([None, rng.randint(0,1649)]),
         'customer_nw_category': rng.randint(1,3), 'branch_code': ''}
    for k in MONEY:
        scale = 10 ** rng.uniform(0, 5.5)
        lo = -scale*0.05 if 'balance' in k else 0
        r[k] = round(rng.uniform(lo, scale), 2)
    r['last_transaction'] = None if rng.random() < 0.15 else (datetime.date(2018,12,31) + datetime.timedelta(days=rng.randint(0,365))).isoformat()
    rows.append(r)
# preprocessing sesuai subbab 3.2 dengan artefak notebook
df = pd.DataFrame(rows).replace('', None)
df['gender'] = df['gender'].fillna('Unknown'); df['occupation'] = df['occupation'].fillna('Unknown')
df['dependents'] = df['dependents'].astype(float).fillna(meta['fill_values']['dependents'])
df['city'] = df['city'].astype(float).fillna(meta['fill_values']['city'])
ref = pd.Timestamp(meta['reference_date']); lt = pd.to_datetime(df['last_transaction'])
df['days_since_last_transaction'] = (ref - lt).dt.days.astype(float).fillna(meta['fill_days'])
df['gender_Male'] = (df.gender=='Male').astype(int); df['gender_Unknown'] = (df.gender=='Unknown').astype(int)
for o in OCC: df['occupation_'+o] = (df.occupation==o).astype(int)
X = df[meta['features']].astype(float).copy()
X[meta['numeric_cols']] = scaler.transform(X[meta['numeric_cols']])
p = model.predict_proba(X)[:, 1]
json.dump({'rows': rows, 'p': p.tolist()}, open(out, 'w'))
print('n', len(rows), 'churn>=0.5', int((p>=0.5).sum()))
