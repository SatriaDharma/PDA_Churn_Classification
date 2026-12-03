import json
import os
import re
from pathlib import Path

from .config import STORAGE_DIR

POLA_ID = re.compile(r'^[A-Za-z0-9_-]{1,40}$')


def id_aman(nilai: str) -> str:
    if not POLA_ID.match(str(nilai)):
        raise ValueError('ID tidak valid.')
    return str(nilai)


def path_dataset(dataset_id: str) -> Path:
    return STORAGE_DIR / 'datasets' / f'{id_aman(dataset_id)}.csv'


def dir_run(artifact_id: str) -> Path:
    return STORAGE_DIR / 'runs' / id_aman(artifact_id)


def dir_job(job_id: str) -> Path:
    return STORAGE_DIR / 'jobs' / id_aman(job_id)


def tulis_json(path: Path, data) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_suffix(path.suffix + '.tmp')
    tmp.write_text(json.dumps(data, ensure_ascii=False, default=str), encoding='utf-8')
    os.replace(tmp, path)


def baca_json(path: Path):
    return json.loads(path.read_text(encoding='utf-8'))
