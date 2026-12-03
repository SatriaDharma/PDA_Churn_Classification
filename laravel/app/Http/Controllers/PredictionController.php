<?php

namespace App\Http\Controllers;

use App\Models\Prediction;
use App\Services\ChurnSchema;
use App\Services\Prediction\ChurnPredictor;
use App\Services\Prediction\ModelUnavailableException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PredictionController extends Controller
{
    public const MAX_BATCH_ROWS = 5000;

    public function index(Request $request, ChurnPredictor $predictor)
    {
        $batch = $request->query('batch');
        $last = session('last_pred_id') ? Prediction::find(session('last_pred_id'))
            : Prediction::where('source', 'form')->latest('pred_id')->first();

        try {
            $model = $predictor->model();
        } catch (ModelUnavailableException) {
            $model = null;
        }

        return view('predictions.index', [
            'tab' => session('tab', $request->query('tab', 'manual')),
            'model' => $model,
            'last' => $last,
            'batch' => $batch,
            'predictions' => ResultController::query($batch)->paginate(8)->withQueryString(),
            'samples' => $this->samples(),
        ]);
    }

    public function manual(Request $request, ChurnPredictor $predictor)
    {
        $raw = $request->only(ChurnSchema::templateColumns());
        $v = ChurnSchema::validate($raw);
        if ($v['errors']) {
            return back()->withErrors($v['errors'])->withInput()->with('error', 'Prediksi tidak dijalankan. Periksa isian yang ditandai.');
        }
        try {
            $res = $predictor->predict([$v['clean']])[0];
            $model = $predictor->model();
        } catch (ModelUnavailableException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $p = Prediction::create([
            'model_id' => $model->model_id,
            'user_id' => $request->user()->user_id,
            'customer_id' => $v['clean']['customer_id'],
            'input_data' => ['raw' => $v['clean'], 'derived' => $res['derived']],
            'predicted_label' => $res['label'],
            'churn_probability' => $res['probability'],
            'source' => 'form',
        ]);

        return redirect()->route('predictions.index')->withInput()->with('last_pred_id', $p->pred_id)
            ->with('success', 'Prediksi selesai: '.($p->predicted_label ? 'CHURN' : 'TIDAK CHURN').' dengan probabilitas churn '.number_format($p->churn_probability, 3, ',', '.').'.')
            ->with('success_note', $v['warnings'] ? implode(' ', $v['warnings']) : null);
    }

    public function batch(Request $request, ChurnPredictor $predictor)
    {
        $back = fn ($msg, $list = []) => redirect()->route('predictions.index', ['tab' => 'batch'])->with('tab', 'batch')->with('error', $msg)->with('error_list', $list);
        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            return $back('Pilih file CSV berisi data nasabah yang akan diprediksi.');
        }
        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            return $back('Format file harus CSV (.csv).');
        }
        $fh = fopen($file->getRealPath(), 'r');
        $header = array_map(fn ($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), fgetcsv($fh, null, ',', '"', '') ?: []);
        $missing = array_values(array_diff(ChurnSchema::requiredBatchColumns(), $header));
        if ($missing) {
            fclose($fh);

            return $back('File ditolak. Kolom yang tidak ditemukan: '.implode(', ', $missing).'. Gunakan template CSV.');
        }
        $rows = [];
        $errors = [];
        $line = 1;
        while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $line++;
            if (count($r) === 1 && trim((string) $r[0]) === '') {
                continue;
            }
            $assoc = [];
            foreach ($header as $i => $h) {
                $assoc[$h] = $r[$i] ?? null;
            }
            $v = ChurnSchema::validate($assoc);
            foreach ($v['errors'] as $msg) {
                $errors[] = "Baris $line: $msg";
            }
            $rows[] = $v['clean'];
            if (count($rows) > self::MAX_BATCH_ROWS || count($errors) >= 10) {
                break;
            }
        }
        fclose($fh);
        if (count($rows) > self::MAX_BATCH_ROWS) {
            return $back('File berisi lebih dari '.number_format(self::MAX_BATCH_ROWS, 0, ',', '.').' baris. Pecah file menjadi beberapa bagian.');
        }
        if ($errors) {
            return $back('File ditolak karena ada isian yang tidak valid.', $errors);
        }
        if (! $rows) {
            return $back('File tidak berisi data nasabah.');
        }

        try {
            $results = $predictor->predict($rows);
            $model = $predictor->model();
        } catch (ModelUnavailableException $e) {
            return $back($e->getMessage());
        }

        $batchId = (string) Str::ulid();
        $now = now();
        $insert = [];
        foreach ($rows as $i => $row) {
            $insert[] = [
                'model_id' => $model->model_id,
                'user_id' => $request->user()->user_id,
                'customer_id' => $row['customer_id'],
                'input_data' => json_encode(['raw' => $row, 'derived' => $results[$i]['derived']]),
                'predicted_label' => $results[$i]['label'],
                'churn_probability' => $results[$i]['probability'],
                'source' => 'csv',
                'batch_id' => $batchId,
                'predicted_at' => $now,
            ];
        }
        foreach (array_chunk($insert, 500) as $chunk) {
            Prediction::insert($chunk);
        }
        $churn = array_sum(array_column($results, 'label'));

        return redirect()->route('predictions.index', ['tab' => 'batch', 'batch' => $batchId])
            ->with('success', number_format(count($rows), 0, ',', '.').' nasabah dari '.$file->getClientOriginalName().' berhasil diprediksi: '
                .number_format($churn, 0, ',', '.').' churn, '.number_format(count($rows) - $churn, 0, ',', '.').' tidak churn.');
    }

    public function template()
    {
        $cols = ChurnSchema::templateColumns();
        $example = $this->samples()[0] ?? [];

        return $this->csv('template_prediksi_churn.csv', $cols, [array_map(fn ($c) => $example[$c] ?? '', $cols)]);
    }

    public function sample()
    {
        $cols = ChurnSchema::templateColumns();

        return $this->csv('contoh_data_uji_TA03.csv', $cols, array_map(fn ($s) => array_map(fn ($c) => $s[$c] ?? '', $cols), $this->samples()));
    }

    private function csv(string $name, array $header, array $rows)
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header, ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, $r, ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Sepuluh data uji mentah TA-03 (Tabel 4.7), dibaca dari contoh-uji/prediksi_batch_10_data_uji.csv. */
    private function samples(): array
    {
        $path = base_path('contoh-uji/prediksi_batch_10_data_uji.csv');
        if (! is_file($path)) {
            return [];
        }
        $fh = fopen($path, 'r');
        $header = fgetcsv($fh, null, ',', '"', '') ?: [];
        $rows = [];
        while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
            if (count($r) === count($header)) {
                $rows[] = array_combine($header, $r);
            }
        }
        fclose($fh);

        return $rows;
    }
}
