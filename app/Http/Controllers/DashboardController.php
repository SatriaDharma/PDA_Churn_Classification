<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Models\MlModel;
use App\Models\Prediction;
use App\Services\DatasetSummary;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(DatasetSummary $summaries)
    {
        $dataset = Dataset::active();
        if ($dataset) {
            $s = $summaries->for($dataset);
            $stats = [
                'source' => 'dataset',
                'total' => $s['total_rows'],
                'churn' => $s['churn'][1],
                'stay' => $s['churn'][0],
                'missing' => array_sum($s['missing']),
            ];
        } else {
            // Belum ada dataset di sistem: tampilkan data yang dipakai melatih model (subbab 3.1.2–3.1.3).
            $stats = ['source' => 'notebook', 'total' => 28382, 'churn' => 5260, 'stay' => 23122, 'missing' => null];
        }

        $best = MlModel::with('evaluation', 'preprocessingRun')->where('is_best', true)->latest('model_id')->first();

        return view('dashboard', [
            'dataset' => $dataset,
            'stats' => $stats,
            'best' => $best,
            'predictionCount' => Prediction::count(),
            'predictedChurn' => Prediction::where('predicted_label', 1)->count(),
            'activities' => $this->activities(),
        ]);
    }

    private function activities(): array
    {
        $items = [];
        foreach (Dataset::orderByDesc('uploaded_at')->limit(5)->get() as $d) {
            $items[] = [$d->uploaded_at, 'Unggah dataset selesai ('.$d->file_name.', '.number_format($d->total_rows, 0, ',', '.').' baris)'];
        }
        foreach (DB::table('preprocessing_runs')->leftJoin('datasets', 'datasets.dataset_id', '=', 'preprocessing_runs.dataset_id')
            ->where('source', 'sistem')->orderByDesc('created_at')->limit(5)
            ->get(['preprocessing_runs.created_at', 'imbalance_method', 'file_name']) as $r) {
            $items[] = [\Carbon\Carbon::parse($r->created_at), 'Preprocessing selesai ('.$r->file_name.($r->imbalance_method === 'smote' ? ', dengan SMOTE' : ', tanpa SMOTE').')'];
        }
        foreach (MlModel::orderByDesc('trained_at')->limit(4)->get() as $m) {
            $items[] = [$m->trained_at, 'Pelatihan model '.$m->scenario.' selesai ('.$m->algorithm.')'.($m->preprocessingRun?->source === 'notebook' ? ' — notebook' : '')];
        }
        $groups = DB::table('predictions')
            ->selectRaw("COALESCE(batch_id, CONCAT('form-', pred_id)) AS g, MAX(predicted_at) AS t, COUNT(*) AS n, MAX(source) AS src")
            ->groupBy('g')->orderByDesc('t')->limit(5)->get();
        foreach ($groups as $g) {
            $items[] = [\Carbon\Carbon::parse($g->t), $g->src === 'csv'
                ? 'Prediksi batch dilakukan untuk '.number_format($g->n, 0, ',', '.').' nasabah'
                : 'Prediksi satu nasabah melalui form'];
        }
        usort($items, fn ($a, $b) => $b[0] <=> $a[0]);

        return array_slice($items, 0, 5);
    }
}
