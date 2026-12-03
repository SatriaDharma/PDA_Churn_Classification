"""Pelatihan berjalan di proses terpisah supaya API tetap responsif.

Status dan hasil ditulis ke storage/jobs/<job_id>/ sehingga bisa dibaca kapan saja
oleh endpoint /jobs (dipolling Laravel).
"""

import multiprocessing as mp
import pickle
import time
import traceback
import uuid
from datetime import datetime, timezone

from .config import STORAGE_DIR
from .storage import baca_json, dir_job, tulis_json

_CTX = mp.get_context('spawn')
_proses = {}


class JobSibuk(Exception):
    pass


def _sekarang():
    return datetime.now(timezone.utc).isoformat(timespec='seconds')


def _status_path(job_id):
    return dir_job(job_id) / 'status.json'


def _tulis_status(job_id, data):
    data['updated_at'] = _sekarang()
    tulis_json(_status_path(job_id), data)


def _job_aktif():
    for job_id, p in list(_proses.items()):
        if p.is_alive():
            return job_id
        _proses.pop(job_id, None)
    return None


def mulai_job(artifact_id: str, params: dict) -> str:
    aktif = _job_aktif()
    if aktif:
        raise JobSibuk(aktif)
    job_id = uuid.uuid4().hex[:12]
    n_iter = params['n_iter']
    _tulis_status(job_id, {
        'job_id': job_id, 'artifact_id': artifact_id, 'status': 'running',
        'stage': 'Menunggu proses dimulai', 'params': params,
        'progress': {'done': 0, 'total': 4 * n_iter + 4, 'scenario': None, 'candidate': None,
                     'n_candidates': n_iter, 'last_f1': None},
        'started_at': _sekarang(), 'finished_at': None, 'message': None, 'log': [],
    })
    p = _CTX.Process(target=worker, args=(str(STORAGE_DIR), job_id, artifact_id, params), daemon=True)
    p.start()
    _proses[job_id] = p
    return job_id


def status_job(job_id: str):
    path = _status_path(job_id)
    if not path.is_file():
        return None
    s = baca_json(path)
    if s['status'] == 'running':
        p = _proses.get(job_id)
        if p is None or not p.is_alive():
            s = baca_json(path)  # worker mungkin baru selesai menulis status akhir
            if s['status'] == 'running':
                s.update({'status': 'failed', 'finished_at': _sekarang(),
                          'message': 'Proses pelatihan berhenti sebelum selesai (layanan ML dimulai ulang atau proses terhenti).'})
                _tulis_status(job_id, s)
    mulai = datetime.fromisoformat(s['started_at'])
    akhir = datetime.fromisoformat(s['finished_at']) if s.get('finished_at') else datetime.now(timezone.utc)
    s['elapsed_seconds'] = round((akhir - mulai).total_seconds(), 1)
    return s


def batalkan_job(job_id: str):
    s = status_job(job_id)
    if s is None:
        return None
    if s['status'] != 'running':
        return s
    p = _proses.get(job_id)
    if p is not None and p.is_alive():
        p.terminate()
        p.join(timeout=5)
    s = baca_json(_status_path(job_id))
    s.update({'status': 'cancelled', 'finished_at': _sekarang(), 'stage': 'Dibatalkan', 'message': 'Pelatihan dibatalkan oleh pengguna.'})
    _tulis_status(job_id, s)
    return status_job(job_id)


def hasil_job(job_id: str):
    path = dir_job(job_id) / 'result.json'
    return baca_json(path) if path.is_file() else None


# ---------------------------------------------------------------- proses pekerja

def worker(storage_dir: str, job_id: str, artifact_id: str, params: dict):
    import os
    os.environ['ML_STORAGE_DIR'] = storage_dir
    from .ml.training import latih_semua
    from .preprocess_service import muat_run
    from .schemas import TrainParams

    status = baca_json(_status_path(job_id))

    def simpan():
        _tulis_status(job_id, status)

    def tahap(teks):
        status['stage'] = teks
        status['log'] = (status['log'] + [teks])[-8:]
        simpan()

    def lapor(sid, n, total, f1, detik):
        pr = status['progress']
        pr['done'] += 1
        pr['scenario'] = sid
        if n is not None:
            pr.update({'candidate': n, 'n_candidates': total, 'last_f1': round(float(f1), 4)})
        simpan()

    try:
        tp = TrainParams(**params)
        X_latih, y_latih, X_uji, y_uji = muat_run(artifact_id)
        ringkasan, paket, tabel_cv = latih_semua(X_latih, y_latih, X_uji, y_uji, tp.n_iter, tp.ke_ruang(),
                                                 lapor=lapor, tahap=tahap)
        folder = dir_job(job_id)
        for sid, p in paket.items():
            with open(folder / f'{sid}.pkl', 'wb') as f:
                pickle.dump(p, f)
            ringkasan['scenarios'][sid]['model_path'] = f'jobs/{job_id}/{sid}.pkl'
        ringkasan.update({'job_id': job_id, 'artifact_id': artifact_id, 'params': params, 'cv_results': tabel_cv})
        tulis_json(folder / 'result.json', ringkasan)
        status.update({'status': 'finished', 'stage': 'Selesai', 'finished_at': _sekarang(),
                       'message': f'Model terbaik: {ringkasan["model_aktif"] or "tidak ada (semua tidak layak)"}'})
        status['progress']['done'] = status['progress']['total']
        simpan()
    except Exception as e:  # noqa: BLE001
        status.update({'status': 'failed', 'finished_at': _sekarang(), 'stage': 'Gagal',
                       'message': f'{type(e).__name__}: {e}', 'trace': traceback.format_exc()[-2000:]})
        simpan()
