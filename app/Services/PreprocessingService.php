<?php

namespace App\Services;

use App\Models\Dataset;
use App\Models\PreprocessingRun;

/**
 * Menyusun hasil per tahap preprocessing (Gambar 3.16, urutan tahap 1–7).
 *
 * Tahap ini belum menjalankan transformasi sungguhan (ditunda ke layanan FastAPI).
 * Angka yang bisa dihitung pasti dari dataset terunggah — jumlah missing value, jumlah "NaT",
 * pembagian stratified 80:20, dan jumlah data setelah SMOTE — dihitung dari data sungguhan.
 * Nilai yang bergantung pada isi data latih (median, modus, reference_date, mean/std)
 * memakai artefak notebook dan diberi label demikian.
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
        7 => ['SMOTE', 'Penyeimbangan data latih'],
    ];

    public function __construct(private DatasetSummary $summary)
    {
    }

    /** Artefak notebook yang menjadi acuan (Tabel 3.9). */
    public static function notebookArtifacts(): array
    {
        $meta = json_decode(file_get_contents(storage_path('app/artefak/notebook_meta.json')), true);

        return [
            'reference_date' => $meta['reference_date'],
            'max_days' => $meta['fill_days'] - 30,
            'median_values' => $meta['fill_values'],
            'feature_columns' => $meta['features'],
            'numeric_columns' => $meta['numeric_cols'],
        ];
    }

    public function run(Dataset $dataset, bool $smote): PreprocessingRun
    {
        $s = $this->summary->for($dataset);
        $art = self::notebookArtifacts();
        $started = microtime(true);
        $stages = self::stageResults(
            $s['total_rows'], $s['churn'][1] ?? 0, $s['missing'], $s['nat_last_transaction'], $smote, $art, 'sistem'
        );

        return PreprocessingRun::create([
            'dataset_id' => $dataset->dataset_id,
            'reference_date' => $art['reference_date'],
            'test_size' => 0.2,
            'random_state' => 42,
            'imbalance_method' => $smote ? 'smote' : 'none',
            'median_values' => $art['median_values'],
            'scaler_path' => 'storage/app/artefak/scaler.pkl',
            'feature_columns' => $art['feature_columns'],
            'max_days' => $art['max_days'],
            'stage_results' => $stages + ['elapsed_seconds' => round(microtime(true) - $started, 3)],
            'source' => 'sistem',
        ]);
    }

    /** Pembagian stratified seperti StratifiedShuffleSplit scikit-learn (_approximate_mode). */
    public static function stratifiedSplit(int $total, int $churn, float $testSize = 0.2): array
    {
        $nTest = (int) ceil($testSize * $total);
        $nTrain = $total - $nTest;
        $counts = [0 => $total - $churn, 1 => $churn];
        $train = self::approximateMode($counts, $nTrain);
        $test = [0 => $counts[0] - $train[0], 1 => $counts[1] - $train[1]];

        return ['train' => $train, 'test' => $test, 'n_train' => $nTrain, 'n_test' => $nTest];
    }

    private static function approximateMode(array $counts, int $draws): array
    {
        $sum = array_sum($counts);
        $floored = [];
        $rem = [];
        foreach ($counts as $k => $c) {
            $cont = $sum > 0 ? $c / $sum * $draws : 0;
            $floored[$k] = (int) floor($cont);
            $rem[$k] = $cont - $floored[$k];
        }
        $need = $draws - array_sum($floored);
        arsort($rem);
        foreach (array_keys($rem) as $k) {
            if ($need <= 0) {
                break;
            }
            $floored[$k]++;
            $need--;
        }

        return $floored;
    }

    public static function stageResults(int $total, int $churn, array $missing, int $nat, bool $smote, array $art, string $source): array
    {
        $split = self::stratifiedSplit($total, $churn);
        $binary = array_values(array_diff($art['feature_columns'], $art['numeric_columns']));
        $fill = $art['median_values'];
        $label = $source === 'notebook' ? 'notebook' : 'artefak notebook';

        $st = [];
        $st[1] = [
            'ringkas' => 'Nilai kosong '.number_format(array_sum($missing), 0, ',', '.').' sel → 0',
            'rincian' => [
                ['gender', $missing['gender'] ?? 0, '"Unknown"'],
                ['occupation', $missing['occupation'] ?? 0, '"Unknown"'],
                ['dependents', $missing['dependents'] ?? 0, 'median = '.ChurnSchema::fmt($fill['dependents'])." ($label)"],
                ['city', $missing['city'] ?? 0, 'modus = '.ChurnSchema::fmt($fill['city'], 0)." ($label)"],
            ],
        ];
        $st[2] = [
            'ringkas' => 'days_since_last_transaction terbentuk',
            'rincian' => [
                ['Tanggal referensi', \Carbon\Carbon::parse($art['reference_date'])->translatedFormat('j F Y')." ($label)"],
                ['Selisih hari terbesar (max_days)', $art['max_days'].' hari'],
                ['Nasabah tanpa transaksi ("NaT")', number_format($nat, 0, ',', '.').' → '.($art['max_days'] + 30).' hari'],
            ],
        ];
        $st[3] = [
            'ringkas' => count($binary).' kolom biner (kategori pertama dihapus)',
            'rincian' => [['Kolom hasil one-hot', implode(', ', $binary)], ['Kategori acuan', 'gender = Female, occupation = Unknown']],
        ];
        $st[4] = [
            'ringkas' => count($art['feature_columns']).' fitur: '.count($art['numeric_columns']).' numerik + '.count($binary).' biner',
            'rincian' => [['Atribut dihapus', 'customer_id, branch_code, last_transaction'], ['Jumlah baris', number_format($total, 0, ',', '.').' (tetap)']],
        ];
        $pct = fn ($a, $b) => $b > 0 ? number_format($a / $b * 100, 1, ',', '.').'%' : '–';
        $st[5] = [
            'ringkas' => 'Latih '.number_format($split['n_train'], 0, ',', '.').' · Uji '.number_format($split['n_test'], 0, ',', '.'),
            'rincian' => [
                ['Data latih', number_format($split['n_train'], 0, ',', '.').' baris, churn '.$pct($split['train'][1], $split['n_train'])],
                ['Data uji', number_format($split['n_test'], 0, ',', '.').' baris, churn '.$pct($split['test'][1], $split['n_test'])],
                ['Pengaturan', 'test_size = 0,2; stratify = churn; random_state = 42'],
            ],
        ];
        $st[6] = [
            'ringkas' => count($art['numeric_columns']).' fitur numerik distandarisasi',
            'rincian' => [['Dasar perhitungan', 'mean dan std dari data latih (scaler.pkl, '.$label.')'], ['Tidak distandarisasi', count($binary).' kolom biner']],
        ];
        $afterSmote = $smote ? [0 => $split['train'][0], 1 => $split['train'][0]] : $split['train'];
        $st[7] = [
            'ringkas' => $smote ? 'Data latih '.number_format(array_sum($afterSmote), 0, ',', '.').' baris (seimbang)' : 'Tidak dijalankan (data latih tetap)',
            'rincian' => [
                ['Data latih sebelum', number_format($split['train'][0], 0, ',', '.').' tidak churn / '.number_format($split['train'][1], 0, ',', '.').' churn'],
                ['Data latih sesudah', number_format($afterSmote[0], 0, ',', '.').' tidak churn / '.number_format($afterSmote[1], 0, ',', '.').' churn'],
                ['Data uji', number_format($split['test'][0], 0, ',', '.').' / '.number_format($split['test'][1], 0, ',', '.').' (tidak diubah)'],
            ],
        ];

        return ['stages' => $st, 'split' => $split, 'train_after' => $afterSmote, 'smote' => $smote];
    }
}
