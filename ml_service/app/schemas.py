from typing import List, Optional, Union

from pydantic import BaseModel, Field, field_validator, model_validator

FITUR_DIIZINKAN = {'sqrt', 'log2'}


class PreprocessIn(BaseModel):
    dataset_id: str = Field(pattern=r'^[A-Za-z0-9_-]{1,40}$')


class RuangLR(BaseModel):
    c_min: float = Field(gt=0, le=1000)
    c_max: float = Field(gt=0, le=1000)
    max_iter: int = Field(ge=10, le=1000)

    @model_validator(mode='after')
    def _urut(self):
        if self.c_min > self.c_max:
            raise ValueError('c_min tidak boleh lebih besar dari c_max.')
        return self


class RuangRF(BaseModel):
    n_estimators: List[int] = Field(min_length=1, max_length=10)
    max_depth: List[Optional[int]] = Field(min_length=1, max_length=10)
    min_samples_leaf_min: int = Field(ge=1, le=200)
    min_samples_leaf_max: int = Field(ge=1, le=200)
    max_features: List[Union[str, float]] = Field(min_length=1, max_length=6)

    @field_validator('n_estimators')
    @classmethod
    def _pohon(cls, v):
        if any(n < 1 or n > 1000 for n in v):
            raise ValueError('n_estimators harus antara 1 dan 1000.')
        return list(dict.fromkeys(v))

    @field_validator('max_depth')
    @classmethod
    def _kedalaman(cls, v):
        if any(d is not None and (d < 1 or d > 100) for d in v):
            raise ValueError('max_depth harus antara 1 dan 100, atau kosong (None).')
        return list(dict.fromkeys(v))

    @field_validator('max_features')
    @classmethod
    def _fitur(cls, v):
        hasil = []
        for f in v:
            if isinstance(f, str) and f in FITUR_DIIZINKAN:
                hasil.append(f)
                continue
            try:
                x = float(f)
            except (TypeError, ValueError):
                raise ValueError('max_features harus sqrt, log2, atau pecahan antara 0 dan 1.')
            if not 0 < x <= 1:
                raise ValueError('max_features pecahan harus lebih dari 0 dan paling besar 1.')
            hasil.append(x)
        return list(dict.fromkeys(hasil))

    @model_validator(mode='after')
    def _urut(self):
        if self.min_samples_leaf_min > self.min_samples_leaf_max:
            raise ValueError('min_samples_leaf minimum tidak boleh lebih besar dari maksimum.')
        return self


class TrainParams(BaseModel):
    n_iter: int = Field(ge=1, le=100)
    lr: RuangLR
    rf: RuangRF

    def ke_ruang(self) -> dict:
        return {
            'lr': {'c_min': self.lr.c_min, 'c_max': self.lr.c_max, 'max_iter': self.lr.max_iter},
            'rf': {'n_estimators': self.rf.n_estimators, 'max_depth': self.rf.max_depth,
                   'min_samples_leaf': [self.rf.min_samples_leaf_min, self.rf.min_samples_leaf_max],
                   'max_features': self.rf.max_features},
        }


class TrainIn(BaseModel):
    artifact_id: str = Field(pattern=r'^[A-Za-z0-9_-]{1,40}$')
    params: TrainParams


class PredictIn(BaseModel):
    job_id: str = Field(pattern=r'^[A-Za-z0-9_-]{1,40}$')
    scenario: str = Field(pattern=r'^S[1-4]$')
    rows: List[dict] = Field(min_length=1)
