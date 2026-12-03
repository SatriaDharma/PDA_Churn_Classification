<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Models\MlModel;
use App\Models\Prediction;
use App\Models\TrainingJob;
use App\Services\DatasetSummary;
use App\Services\TrainingService;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(DatasetSummary $summaries, TrainingService $training)
    {
        $training->syncPending();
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
            $stats = ['source' => 'none', 'total' => 0, 'churn' => 0, 'stay' => 0, 'missing' => null];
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
            ->get(['preprocessing_runs.created_at', 'file_name']) as $r) {
            $items[] = [\Carbon\Carbon::parse($r->created_at), 'Preprocessing selesai ('.$r->file_name.', 7 tahap)'];
        }
        foreach (TrainingJob::where('status', '!=', 'running')->orderByDesc('tj_id')->limit(4)->get() as $j) {
            $best = $j->selection['model_aktif'] ?? null;
            $items[] = [$j->finished_at ?? $j->started_at, match ($j->status) {
                'finished' => 'Pelatihan model selesai ('.($best ? 'model terbaik '.$best : 'tidak ada model yang layak').')',
                'cancelled' => 'Pelatihan model dibatalkan',
                default => 'Pelatihan model gagal',
            }];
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
