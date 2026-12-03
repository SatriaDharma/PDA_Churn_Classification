<?php

namespace App\Services\Prediction;

use App\Models\MlModel;

/**
 * Kontrak layanan prediksi. Implementasinya FastApiPredictor, yang memanggil layanan ML (POST /predict).
 */
interface ChurnPredictor
{
    /** @throws ModelUnavailableException */
    public function model(): MlModel;

    /**
     * @param  array<int, array<string,mixed>>  $rows  baris yang sudah lolos ChurnSchema::validate()
     * @return array<int, array{probability: float, label: int, derived: array<string,mixed>}>
     *
     * @throws ModelUnavailableException
     */
    public function predict(array $rows): array;
}
