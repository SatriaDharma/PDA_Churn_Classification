<?php

namespace App\Services\Prediction;

use App\Models\MlModel;
use App\Services\ChurnSchema;
use App\Services\Ml\MlServiceClient;
use App\Services\Ml\MlServiceException;

/**
 * Prediksi lewat layanan ML (FastAPI). Model yang dipakai adalah model terbaik hasil pelatihan terakhir
 * (ml_models.is_best); preprocessing memakai artefak yang tersimpan bersama model di layanan ML,
 * sehingga hasilnya identik dengan notebook.
 */
class FastApiPredictor implements ChurnPredictor
{
    private ?MlModel $model = null;

    public function __construct(private MlServiceClient $ml)
    {
    }

    public function model(): MlModel
    {
        if ($this->model) {
            return $this->model;
        }
        $model = MlModel::best();
        if (! $model || ! $model->job_id) {
            throw new ModelUnavailableException('Model belum tersedia. Jalankan pelatihan di halaman Model Training sampai ada model yang layak.');
        }

        return $this->model = $model;
    }

    public function predict(array $rows): array
    {
        $model = $this->model();
        $fields = array_keys(array_filter(ChurnSchema::fields(), fn ($f) => $f['kind'] !== 'id'));
        $payload = array_map(fn ($r) => array_intersect_key($r, array_flip($fields)), array_values($rows));

        $out = [];
        try {
            foreach (array_chunk($payload, 2000) as $i => $chunk) {
                foreach ($this->ml->predict($model->job_id, $model->scenario, $chunk) as $j => $res) {
                    $out[$i * 2000 + $j] = [
                        'probability' => (float) $res['probability'],
                        'label' => (int) $res['label'],
                        'derived' => $res['derived'],
                    ];
                }
            }
        } catch (MlServiceException $e) {
            throw new ModelUnavailableException($e->getMessage());
        }

        return $out;
    }
}
