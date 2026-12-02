<?php

namespace App\Http\Controllers;

use App\Models\Prediction;
use App\Services\ChurnSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ResultController extends Controller
{
    public static function query(?string $batch): Builder
    {
        return Prediction::with('model', 'user')
            ->when($batch, fn ($q) => $q->where('batch_id', $batch))
            ->orderByDesc('predicted_at')->orderByDesc('pred_id');
    }

    public function index(Request $request)
    {
        $batch = $request->query('batch');

        return view('results.index', [
            'batch' => $batch,
            'predictions' => self::query($batch)->paginate(10)->withQueryString(),
            'totals' => ['all' => Prediction::count(), 'churn' => Prediction::where('predicted_label', 1)->count()],
        ]);
    }

    public function show(Prediction $prediction)
    {
        return view('results.show', ['p' => $prediction->load('model.preprocessingRun', 'user')]);
    }

    /** Ekspor CSV (TC-39–TC-41): isi sama dengan tabel yang tampil, termasuk filter batch. */
    public function export(Request $request)
    {
        $batch = $request->query('batch');
        $q = self::query($batch);
        if (! (clone $q)->exists()) {
            return back()->with('error', 'Belum ada hasil prediksi untuk diekspor.');
        }
        $cols = ChurnSchema::templateColumns();
        $name = 'hasil_prediksi_churn_'.now()->format('Ymd_His').($batch ? '_batch' : '').'.csv';

        return response()->streamDownload(function () use ($q, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_merge(['no', 'pred_id', 'waktu_prediksi', 'prediksi', 'predicted_label', 'churn_probability', 'model', 'sumber', 'batch_id', 'pengguna'], $cols), ',', '"', '');
            $no = 0;
            $q->chunk(1000, function ($chunk) use ($out, $cols, &$no) {
                foreach ($chunk as $p) {
                    $raw = $p->input_data['raw'] ?? [];
                    $line = array_merge([
                        ++$no, $p->pred_id, $p->predicted_at->format('Y-m-d H:i:s'),
                        $p->predicted_label ? 'Churn' : 'Tidak churn', $p->predicted_label,
                        number_format($p->churn_probability, 3, '.', ''), $p->model?->label(), $p->source, $p->batch_id, $p->user?->email,
                    ], array_map(fn ($c) => $raw[$c] ?? '', $cols));
                    // cegah formula injection saat dibuka di spreadsheet
                    $line = array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && ! is_numeric($v) ? "'".$v : $v, $line);
                    fputcsv($out, $line, ',', '"', '');
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
