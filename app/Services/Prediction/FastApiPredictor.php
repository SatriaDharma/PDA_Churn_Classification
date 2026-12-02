<?php

namespace App\Services\Prediction;

use App\Models\MlModel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Prediksi lewat layanan FastAPI (folder api/), yang memuat model_terbaik.pkl,
 * scaler.pkl, dan preprocessing_params.json hasil notebook.
 */
class FastApiPredictor implements ChurnPredictor
{
    private ?MlModel $model = null;

    public function model(): MlModel
    {
        if ($this->model) {
            return $this->model;
        }
        $model = MlModel::best();
        if (! $model || ! $model->preprocessingRun) {
            throw new ModelUnavailableException('Model belum tersedia. Latih dan simpan model terlebih dahulu sebelum menjalankan prediksi.');
        }

        return $this->model = $model;
    }

    public function predict(array $rows): array
    {
        $this->model();
        $url = rtrim((string) config('services.churn_api.url'), '/');

        try {
            $res = Http::acceptJson()
                ->timeout((int) config('services.churn_api.timeout', 60))
                ->post($url.'/predict', ['rows' => array_values($rows)]);
        } catch (ConnectionException) {
            throw new ModelUnavailableException('Layanan model (FastAPI) tidak dapat dihubungi di '.$url.'. Jalankan dulu: uvicorn api.main:app --port 8001');
        }

        if ($res->failed()) {
            $detail = $res->json('detail');
            $detail = is_string($detail) ? $detail : 'HTTP '.$res->status();
            throw new ModelUnavailableException('Layanan model menolak permintaan: '.$detail);
        }

        $results = $res->json('results');
        if (! is_array($results) || count($results) !== count($rows)) {
            throw new ModelUnavailableException('Jawaban layanan model tidak lengkap.');
        }

        // kunci hasil disamakan dengan kunci baris masukan, seperti PhpForestPredictor
        $out = [];
        foreach (array_keys($rows) as $n => $key) {
            $r = $results[$n];
            $out[$key] = ['probability' => (float) $r['probability'], 'label' => (int) $r['label'], 'derived' => $r['derived']];
        }

        return $out;
    }
}
