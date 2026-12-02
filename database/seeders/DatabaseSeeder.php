<?php

namespace Database\Seeders;

use App\Models\Evaluation;
use App\Models\MlModel;
use App\Models\PreprocessingRun;
use App\Models\User;
use App\Services\PreprocessingService;
use Illuminate\Database\Seeder;

/**
 * Data awal: dua akun uji dan hasil keempat skenario dari notebook (Tabel 3.16–3.20).
 * Sumber angka: storage/app/artefak (hasil.rar, model_terbaik.json, scaler.pkl).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create(['name' => 'Analis Data (uji)', 'email' => 'analis@churn.test', 'password_hash' => 'rahasia123', 'role' => User::ROLE_ANALIS]);
        User::create(['name' => 'Manajer Bank (uji)', 'email' => 'manajer@churn.test', 'password_hash' => 'rahasia123', 'role' => User::ROLE_MANAJER]);

        $meta = json_decode(file_get_contents(storage_path('app/artefak/notebook_meta.json')), true);
        $best = json_decode(file_get_contents(storage_path('app/artefak/model_terbaik.json')), true);
        $art = PreprocessingService::notebookArtifacts();
        $trainedAt = '2026-11-29 09:21:00';

        // Angka dataset asli dari subbab 3.1.2–3.1.3.
        $missing = ['gender' => 525, 'dependents' => 2463, 'occupation' => 80, 'city' => 803];
        $runs = [];
        foreach (['none' => false, 'smote' => true] as $method => $smote) {
            $runs[$method] = PreprocessingRun::create([
                'dataset_id' => null,
                'reference_date' => $art['reference_date'],
                'test_size' => 0.2,
                'random_state' => 42,
                'imbalance_method' => $method,
                'median_values' => $art['median_values'],
                'scaler_path' => 'storage/app/artefak/scaler.pkl',
                'feature_columns' => $art['feature_columns'],
                'max_days' => $art['max_days'],
                'stage_results' => PreprocessingService::stageResults(28382, 5260, $missing, 3223, $smote, $art, 'notebook'),
                'source' => 'notebook',
                'created_at' => $trainedAt,
            ]);
        }

        $lr = ['solver' => 'lbfgs', 'C' => 1.0, 'penalty' => 'l2', 'max_iter' => 1000, 'random_state' => 42, 'threshold' => 0.5];
        $rf = $best['konfigurasi'] + ['threshold' => 0.5];
        $scen = [
            'S1' => ['Logistic Regression', 'none', $lr],
            'S2' => ['Logistic Regression', 'smote', $lr],
            'S3' => ['Random Forest', 'none', $rf],
            'S4' => ['Random Forest', 'smote', $rf],
        ];
        $metrics = collect($meta['results']['tabel_3_18_metrik'])->keyBy('Skenario');
        $cms = collect($meta['results']['tabel_3_17_confusion_matrix'])->mapWithKeys(fn ($r) => [substr($r['Skenario'], 0, 2) => $r]);
        $over = collect($meta['results']['tabel_3_20_overfitting'])->mapWithKeys(fn ($r) => [substr($r['Skenario'], 0, 2) => $r]);

        foreach ($scen as $code => [$algo, $method, $hp]) {
            $model = MlModel::create([
                'prep_id' => $runs[$method]->prep_id,
                'algorithm' => $algo,
                'hyperparameters' => $hp,
                // Hanya model terbaik yang diekspor dari notebook sebagai berkas .pkl.
                'model_path' => $code === 'S4' ? 'storage/app/artefak/model_terbaik.pkl' : null,
                'scenario' => $code,
                'is_best' => $code === $best['skenario'],
                'training_seconds' => $code === 'S4' ? $best['waktu_latih_detik'] : null,
                'trained_at' => $trainedAt,
            ]);
            $m = $metrics[$code];
            $cm = $cms[$code];
            $scores = match ($code) {
                'S4' => array_map(fn ($r) => ['feature' => $r['Fitur'], 'value' => $r['Importance (MDI)']], $meta['results']['feature_importance_rf']),
                'S2' => array_map(fn ($r) => ['feature' => $r['Fitur'], 'value' => $r['Koefisien (beta)'], 'odds' => $r['Odds ratio (e^beta)']], $meta['results']['koefisien_lr']),
                default => null,
            };
            Evaluation::create([
                'model_id' => $model->model_id,
                'accuracy' => $m['Accuracy'],
                'precision_score' => $m['Precision'],
                'recall' => $m['Recall'],
                'f1_score' => $m['F1-score'],
                'roc_auc' => $m['ROC-AUC'],
                'confusion_matrix' => ['TP' => $cm['TP'], 'FN' => $cm['FN'], 'FP' => $cm['FP'], 'TN' => $cm['TN']],
                'roc_curve' => $meta['roc'][$code],
                'f1_train' => $over[$code]['F1-score data latih'],
                'feature_scores' => $scores,
            ]);
        }
    }
}
