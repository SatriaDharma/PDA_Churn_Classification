"""Membangun notebook dari kode modul ml_service, sehingga notebook dan layanan FastAPI memakai kode yang sama.

Pemakaian (dari folder ml_service):
    python tools/build_notebook.py                  # notebook penuh -> ../notebook/Notebook_Klasifikasi_Churn.ipynb
    python tools/build_notebook.py --uji            # versi kecil untuk uji cepat
"""
import argparse
import importlib
import inspect
import re
import sys
from pathlib import Path

import nbformat

RAIZ = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(RAIZ))
sys.path.insert(0, str(Path(__file__).resolve().parent))

import notebook_cells  # noqa: E402

MODUL = ['app.ml.split', 'app.ml.preprocessing', 'app.ml.smote', 'app.ml.logistic_regression',
         'app.ml.random_forest', 'app.ml.metrics', 'app.ml.tuning', 'app.ml.selection']


def sumber(nama):
    for m in MODUL:
        modul = importlib.import_module(m)
        obj = getattr(modul, nama, None)
        if obj is not None and getattr(obj, '__module__', None) == m:
            return inspect.getsource(obj).rstrip()
    raise KeyError(nama)


def bangun(path, n_iter, pohon, subsample=None):
    sel = []
    for jenis, src in notebook_cells.CELLS:
        src = src.replace('__N_ITER__', str(n_iter)).replace('__RF_TREES__', str(pohon))
        src = re.sub(r'@@(\w+)@@', lambda m: sumber(m.group(1)), src)
        if jenis == 'md':
            sel.append(nbformat.v4.new_markdown_cell(src))
        else:
            sel.append(nbformat.v4.new_code_cell(src))
            if subsample and 'read_csv' in src and 'parse_dates' in src:
                sel.append(nbformat.v4.new_code_cell(f'df = df.sample({subsample}, random_state=1).reset_index(drop=True)'))
    nb = nbformat.v4.new_notebook()
    nb.cells = sel
    nb.metadata['kernelspec'] = {'display_name': 'Python 3', 'language': 'python', 'name': 'python3'}
    nb.metadata['language_info'] = {'name': 'python'}
    nbformat.write(nb, path)


if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('--uji', action='store_true')
    ap.add_argument('--keluar')
    a = ap.parse_args()
    if a.uji:
        bangun(a.keluar or str(RAIZ / 'tools' / 'notebook_uji.ipynb'), 2, [10, 20], subsample=4000)
    else:
        bangun(a.keluar or str(RAIZ.parent / 'notebook' / 'Notebook_Klasifikasi_Churn.ipynb'), 20, [50, 100, 150])
    print('notebook dibuat')
