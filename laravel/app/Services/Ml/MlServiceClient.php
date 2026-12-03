<?php

namespace App\Services\Ml;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien HTTP untuk layanan ML (FastAPI). Seluruh komunikasi Laravel ↔ Python lewat kelas ini.
 *
 * Endpoint: PUT /datasets/{id}, POST /preprocess, POST /train, GET /jobs/{id},
 * GET /jobs/{id}/result, POST /jobs/{id}/cancel, POST /predict, GET /health.
 */
class MlServiceClient
{
    private function http(bool $long = false): PendingRequest
    {
        $cfg = config('services.ml');
        $req = Http::baseUrl($cfg['url'])
            ->acceptJson()
            ->timeout($long ? $cfg['long_timeout'] : $cfg['timeout'])
            ->connectTimeout(5);
        if (! empty($cfg['key'])) {
            $req = $req->withHeaders(['X-API-Key' => $cfg['key']]);
        }

        return $req;
    }

    private function send(callable $call): array
    {
        try {
            /** @var Response $res */
            $res = $call();
        } catch (ConnectionException $e) {
            throw new MlServiceException(
                'Layanan ML tidak dapat dihubungi di '.config('services.ml.url').'. '.
                'Pastikan FastAPI sudah berjalan (uvicorn app.main:app --port 8001 di folder ml_service) dan ML_SERVICE_URL di .env sudah benar.'
            );
        }
        if ($res->successful()) {
            return $res->json() ?? [];
        }
        throw new MlServiceException($this->errorMessage($res), $res->status());
    }

    private function errorMessage(Response $res): string
    {
        $detail = $res->json('detail');
        if ($res->status() === 401) {
            return 'Layanan ML menolak kunci akses. Samakan ML_SERVICE_KEY di Laravel dengan ML_API_KEY di ml_service/.env.';
        }
        if (is_array($detail)) {
            // Galat validasi pydantic: [{loc: [...], msg: "..."}]
            $parts = [];
            foreach ($detail as $d) {
                $loc = collect($d['loc'] ?? [])->reject(fn ($x) => in_array($x, ['body', 'params'], true))->implode('.');
                $msg = preg_replace('/^Value error, /', '', (string) ($d['msg'] ?? ''));
                $parts[] = trim(($loc ? $loc.': ' : '').$msg);
            }

            return 'Parameter ditolak layanan ML: '.implode('; ', $parts);
        }
        if (is_string($detail) && $detail !== '') {
            return $detail;
        }

        return 'Layanan ML mengembalikan galat HTTP '.$res->status().'.';
    }

    public function health(): array
    {
        return $this->send(fn () => $this->http()->get('/health'));
    }

    /** Pemeriksaan cepat (maks. 3 detik) untuk lencana status layanan di halaman. */
    public function isOnline(): bool
    {
        try {
            return Http::baseUrl(config('services.ml.url'))->timeout(3)->connectTimeout(2)->get('/health')->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Mengirim berkas CSV dataset; layanan memvalidasi kolom dan jumlah data. */
    public function uploadDataset(string $datasetId, string $csvPath): array
    {
        return $this->send(fn () => $this->http(true)
            ->attach('file', fopen($csvPath, 'r'), 'dataset.csv', ['Content-Type' => 'text/csv'])
            ->put('/datasets/'.rawurlencode($datasetId)));
    }

    public function preprocess(string $datasetId): array
    {
        return $this->send(fn () => $this->http(true)->post('/preprocess', ['dataset_id' => $datasetId]));
    }

    /** @return string job_id */
    public function startTraining(string $artifactId, array $params): string
    {
        $res = $this->send(fn () => $this->http()->post('/train', ['artifact_id' => $artifactId, 'params' => $params]));

        return $res['job_id'];
    }

    public function job(string $jobId): array
    {
        return $this->send(fn () => $this->http()->get('/jobs/'.rawurlencode($jobId)));
    }

    public function result(string $jobId): array
    {
        return $this->send(fn () => $this->http(true)->get('/jobs/'.rawurlencode($jobId).'/result'));
    }

    public function cancel(string $jobId): array
    {
        return $this->send(fn () => $this->http()->post('/jobs/'.rawurlencode($jobId).'/cancel'));
    }

    /** @return array<int, array{probability: float, label: int, derived: array}> */
    public function predict(string $jobId, string $scenario, array $rows): array
    {
        $res = $this->send(fn () => $this->http(true)->post('/predict', [
            'job_id' => $jobId, 'scenario' => $scenario, 'rows' => array_values($rows),
        ]));

        return $res['results'];
    }
}
