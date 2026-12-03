import pickle
from collections import OrderedDict

from fastapi import APIRouter, Depends, FastAPI, File, Header, HTTPException, UploadFile

from . import config
from .data import DataError, validasi_dataset
from .jobs import JobSibuk, batalkan_job, hasil_job, mulai_job, status_job
from .ml.inference import prediksi
from .preprocess_service import jalankan_preprocessing
from .schemas import PredictIn, PreprocessIn, TrainIn
from .storage import dir_job, id_aman, path_dataset

app = FastAPI(title='Layanan ML Klasifikasi Churn', version='1.0.0')


def cek_kunci(x_api_key: str | None = Header(default=None)):
    if config.API_KEY and x_api_key != config.API_KEY:
        raise HTTPException(status_code=401, detail='API key layanan ML tidak valid.')


router = APIRouter(dependencies=[Depends(cek_kunci)])
_cache_model: 'OrderedDict[tuple, dict]' = OrderedDict()


@app.get('/health')
def health():
    return {'status': 'ok', 'service': 'churn-ml', 'version': app.version}


@router.put('/datasets/{dataset_id}')
async def unggah_dataset(dataset_id: str, file: UploadFile = File(...)):
    try:
        path = path_dataset(dataset_id)
    except ValueError:
        raise HTTPException(422, 'ID dataset tidak valid.')
    sementara = path.with_suffix('.tmp')
    with open(sementara, 'wb') as f:
        while chunk := await file.read(1024 * 1024):
            f.write(chunk)
    try:
        info = validasi_dataset(sementara, config.MIN_BARIS_DATASET, config.MIN_CHURN_DATASET)
    except DataError as e:
        sementara.unlink(missing_ok=True)
        raise HTTPException(422, str(e))
    sementara.replace(path)
    return {'dataset_id': dataset_id, **info}


@router.post('/preprocess')
def preprocess(body: PreprocessIn):
    try:
        return jalankan_preprocessing(body.dataset_id)
    except FileNotFoundError as e:
        raise HTTPException(404, str(e))


@router.post('/train', status_code=202)
def latih(body: TrainIn):
    from .storage import dir_run
    if not (dir_run(body.artifact_id) / 'meta.json').is_file():
        raise HTTPException(404, 'Artefak preprocessing tidak ditemukan. Jalankan preprocessing ulang.')
    try:
        job_id = mulai_job(body.artifact_id, body.params.model_dump())
    except JobSibuk as e:
        raise HTTPException(409, f'Masih ada pelatihan yang berjalan (job {e}). Tunggu selesai atau batalkan lebih dulu.')
    return {'job_id': job_id}


@router.get('/jobs/{job_id}')
def baca_status(job_id: str):
    try:
        id_aman(job_id)
    except ValueError:
        raise HTTPException(422, 'ID job tidak valid.')
    s = status_job(job_id)
    if s is None:
        raise HTTPException(404, 'Job tidak ditemukan.')
    return s


@router.get('/jobs/{job_id}/result')
def baca_hasil(job_id: str):
    try:
        id_aman(job_id)
    except ValueError:
        raise HTTPException(422, 'ID job tidak valid.')
    s = status_job(job_id)
    if s is None:
        raise HTTPException(404, 'Job tidak ditemukan.')
    if s['status'] != 'finished':
        raise HTTPException(409, f'Job belum selesai (status: {s["status"]}).')
    return hasil_job(job_id)


@router.post('/jobs/{job_id}/cancel')
def batalkan(job_id: str):
    try:
        id_aman(job_id)
    except ValueError:
        raise HTTPException(422, 'ID job tidak valid.')
    s = batalkan_job(job_id)
    if s is None:
        raise HTTPException(404, 'Job tidak ditemukan.')
    return s


def _muat_model(job_id: str, scenario: str):
    kunci = (job_id, scenario)
    if kunci in _cache_model:
        _cache_model.move_to_end(kunci)
        return _cache_model[kunci]
    path = dir_job(job_id) / f'{scenario}.pkl'
    if not path.is_file():
        raise HTTPException(404, 'Model tidak ditemukan di layanan ML. Latih ulang model.')
    with open(path, 'rb') as f:
        paket = pickle.load(f)
    _cache_model[kunci] = paket
    while len(_cache_model) > 4:
        _cache_model.popitem(last=False)
    return paket


@router.post('/predict')
def prediksi_churn(body: PredictIn):
    if len(body.rows) > config.MAKS_BARIS_PREDIKSI:
        raise HTTPException(413, f'Maksimal {config.MAKS_BARIS_PREDIKSI} baris per permintaan.')
    paket = _muat_model(body.job_id, body.scenario)
    return {'job_id': body.job_id, 'scenario': body.scenario, 'results': prediksi(paket, body.rows)}


app.include_router(router)
