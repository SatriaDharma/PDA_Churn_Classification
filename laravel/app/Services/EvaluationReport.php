<?php

namespace App\Services;

use App\Models\MlModel;
use App\Models\PreprocessingRun;
use App\Models\TrainingJob;

/**
 * Menyusun hasil evaluasi dan perbandingan keempat skenario (subbab 3.5.6–3.5.7)
 * dari pelatihan terakhir yang hasilnya sudah diimpor (ml_models, evaluations, training_jobs).
 *
 * Kelayakan dan model terbaik ditentukan layanan ML dari hasil cross-validation data latih
 * (sama dengan notebook); data uji hanya dipakai untuk pelaporan akhir.
 */
class EvaluationReport
{
    public function build(): array
    {
        $job = TrainingJob::latestImported();
        if (! $job) {
            return ['empty' => true];
        }
        $models = MlModel::with('evaluation')->where('job_id', $job->job_id)->whereHas('evaluation')->orderBy('scenario')->get();
        if ($models->isEmpty()) {
            return ['empty' => true];
        }
        $sel = $job->selection ?? [];

        $rows = $models->map(function (MlModel $m) {
            $e = $m->evaluation;

            return [
                'model' => $m,
                'eval' => $e,
                'code' => $m->scenario,
                'algorithm' => $m->algorithm,
                'smote' => $m->usesSmote(),
                'eligible' => $m->eligibility === 'layak',
                'equivalent' => $m->is_equivalent,
                'best' => $m->is_best,
                'cv' => $m->cv_scores ?? [],
                'gap' => $e->f1_train !== null ? $e->f1_train - $e->f1_score : null,
            ];
        })->keyBy('code');

        $best = $rows->first(fn ($r) => $r['best']);

        $effect = [];
        foreach ([['Logistic Regression', 'S1', 'S2'], ['Random Forest', 'S3', 'S4']] as [$algo, $base, $sm]) {
            if (isset($rows[$base], $rows[$sm])) {
                $d = [];
                foreach (['precision_score', 'recall', 'f1_score', 'roc_auc'] as $k) {
                    $d[$k] = round($rows[$sm]['eval']->$k, 3) - round($rows[$base]['eval']->$k, 3);
                }
                $effect[] = ['algorithm' => $algo, 'label' => "$sm − $base", 'diff' => $d];
            }
        }

        $run = PreprocessingRun::find($job->prep_id);
        $cm = $models->first()->evaluation->confusion_matrix;

        $importance = $models->first(fn ($m) => $m->algorithm === 'Random Forest' && $m->scenario === 'S4' && $m->evaluation->feature_scores)
            ?? $models->first(fn ($m) => $m->algorithm === 'Random Forest' && $m->evaluation->feature_scores);
        $coef = $models->first(fn ($m) => $m->algorithm === 'Logistic Regression' && $m->scenario === 'S2' && $m->evaluation->feature_scores)
            ?? $models->first(fn ($m) => $m->algorithm === 'Logistic Regression' && $m->evaluation->feature_scores);

        return [
            'empty' => false,
            'job' => $job,
            'rows' => $rows,
            'best' => $best,
            'baseline_f1' => $sel['baseline_f1'] ?? 0,
            'selection' => $sel,
            'test_total' => array_sum($cm),
            'effect' => $effect,
            'split' => $run?->stage_results['split'] ?? null,
            'train_after' => $run?->stage_results['train_after'] ?? null,
            'importance' => $importance,
            'coef' => $coef,
            'source' => 'sistem',
        ];
    }

    public static function f(float|int|null $x, int $dec = 3, bool $sign = false): string
    {
        if ($x === null) {
            return '–';
        }
        $s = number_format(abs($x) < 0.0005 && $dec === 3 ? 0 : $x, $dec, ',', '.');
        if ($sign && $x > 0) {
            $s = '+'.$s;
        }

        return str_replace('-', '−', $s);
    }
}
