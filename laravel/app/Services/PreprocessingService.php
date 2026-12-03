<?php

namespace App\Services;

use App\Models\Dataset;
use App\Models\PreprocessingRun;
use App\Services\Ml\MlServiceClient;
use App\Services\Ml\MlServiceException;
use Illuminate\Support\Facades\DB;

/**
 * Preprocessing dijalankan oleh layanan ML (FastAPI) dengan tujuh tahap tetap sesuai PPT / Gambar 3.16.
 * Laravel hanya mengekspor dataset aktif dari database ke CSV, memanggil layanan, lalu mencatat
 * hasilnya di preprocessing_runs. Tidak ada pilihan tahap: semua tahap selalu dijalankan,
 * dan SMOTE (tahap 7) dipakai oleh skenario S2 dan S4 pada pelatihan.
 */
class PreprocessingService
{
    public const STAGES = [
        1 => ['Missing Value', 'Penanganan data kosong'],
        2 => ['Feature Engineering', 'Pembuatan fitur baru'],
        3 => ['Encoding', 'Konversi data kategorikal'],
        4 => ['Attribute Selection', 'Pemilihan fitur relevan'],
        5 => ['Train-Test Split', 'Pembagian data latih dan uji'],
        6 => ['Standardization', 'Penskalaan fitur'],
        7 => ['SMOTE', 'Penyeimbangan data latih (dipakai S2 dan S4)'],
    ];

    public function __construct(private MlServiceClient $ml)
    {
    }

    /** @throws MlServiceException */
    public function run(Dataset $dataset): PreprocessingRun
    {
        $serviceId = 'ds'.$dataset->dataset_id;
        $csv = $this->exportCsv($dataset);
        try {
            $this->ml->uploadDataset($serviceId, $csv);
        } finally {
            @unlink($csv);
        }
        $res = $this->ml->preprocess($serviceId);

        return PreprocessingRun::create([
            'dataset_id' => $dataset->dataset_id,
            'artifact_id' => $res['artifact_id'],
            'reference_date' => $res['reference_date'],
            'test_size' => $res['test_size'],
            'random_state' => $res['random_state'],
            'imbalance_method' => 'smote',
            'median_values' => $res['median_values'],
            'scaler_path' => $res['scaler_path'],
            'feature_columns' => $res['feature_columns'],
            'max_days' => $res['max_days'],
            'stage_results' => $res['stage_results'] + ['elapsed_seconds' => $res['elapsed_seconds']],
            'source' => 'sistem',
        ]);
    }

    /** Menulis customer_records dataset ke berkas CSV sementara (21 kolom, urutan sama dengan berkas asli). */
    private function exportCsv(Dataset $dataset): string
    {
        $path = tempnam(sys_get_temp_dir(), 'churn_');
        $out = fopen($path, 'w');
        $cols = ChurnSchema::DATASET_COLUMNS;
        $oldPrecision = ini_set('precision', '-1'); // angka desimal ditulis utuh, tanpa pembulatan 14 digit
        fputcsv($out, $cols, ',', '"', '');
        foreach (DB::table('customer_records')->where('dataset_id', $dataset->dataset_id)->orderBy('record_id')->select($cols)->cursor() as $row) {
            $line = [];
            foreach ($cols as $c) {
                $v = $row->$c;
                $line[] = $v === null ? '' : (string) $v;
            }
            fputcsv($out, $line, ',', '"', '');
        }
        fclose($out);
        if ($oldPrecision !== false) {
            ini_set('precision', $oldPrecision);
        }

        return $path;
    }
}
