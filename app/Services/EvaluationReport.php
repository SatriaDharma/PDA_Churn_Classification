<?php

namespace App\Services;

use App\Models\MlModel;
use App\Models\PreprocessingRun;

/**
 * Menyusun hasil evaluasi dan perbandingan keempat skenario (subbab 3.5.6–3.5.7)
 * dari tabel ml_models dan evaluations.
 */
class EvaluationReport
{
    public function build(): array
    {
        $models = MlModel::with(['evaluation', 'preprocessingRun'])
            ->whereNotNull('scenario')->whereHas('evaluation')
            ->orderByDesc('model_id')->get()
            ->unique('scenario')->sortBy('scenario')->values();

        if ($models->isEmpty()) {
            return ['empty' => true];
        }

        $cm = $models->first()->evaluation->confusion_matrix;
        $testTotal = array_sum($cm);
        $testChurn = $cm['TP'] + $cm['FN'];
        $prev = $testTotal ? $testChurn / $testTotal : 0;
        // F1 model pembanding yang memprediksi semua nasabah churn: precision = prevalensi, recall = 1 (subbab 3.5.7.2)
        $baselineF1 = $prev ? 2 * $prev / (1 + $prev) : 0;

        $rows = $models->map(function (MlModel $m) use ($baselineF1) {
            $e = $m->evaluation;
            $eligible = $e->roc_auc > 0.5 && round($e->f1_score, 3) > round($baselineF1, 3);

            return [
                'model' => $m,
                'eval' => $e,
                'code' => $m->scenario,
                'algorithm' => $m->algorithm,
                'smote' => $m->preprocessingRun?->usesSmote() ?? false,
                'eligible' => $eligible,
                'gap' => $e->f1_train !== null ? $e->f1_train - $e->f1_score : null,
            ];
        })->keyBy('code');

        // Aturan keputusan Tabel 3.22: F1 → recall → ROC-AUC → kesederhanaan (urutan skenario)
        $best = $rows->filter(fn ($r) => $r['eligible'])->sort(function ($a, $b) {
            foreach (['f1_score', 'recall', 'roc_auc'] as $k) {
                $d = round($b['eval']->$k, 3) <=> round($a['eval']->$k, 3);
                if ($d !== 0) {
                    return $d;
                }
            }

            return strcmp($a['code'], $b['code']);
        })->first();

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

        $smoteRun = PreprocessingRun::where('imbalance_method', 'smote')->whereIn('prep_id', $models->pluck('prep_id'))->first();
        $split = $smoteRun?->stage_results['split'] ?? null;
        $after = $smoteRun?->stage_results['train_after'] ?? null;

        $importance = $models->first(fn ($m) => $m->algorithm === 'Random Forest' && $m->evaluation->feature_scores);
        $coef = $models->first(fn ($m) => $m->algorithm === 'Logistic Regression' && $m->evaluation->feature_scores);

        return [
            'empty' => false,
            'rows' => $rows,
            'best' => $best,
            'baseline_f1' => $baselineF1,
            'test_total' => $testTotal,
            'effect' => $effect,
            'split' => $split,
            'train_after' => $after,
            'importance' => $importance,
            'coef' => $coef,
            'source' => $models->first()->preprocessingRun?->source,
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
