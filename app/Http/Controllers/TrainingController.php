<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Services\EvaluationReport;
use Illuminate\Http\Request;

class TrainingController extends Controller
{
    public const ALGORITHMS = ['lr' => 'Logistic Regression', 'rf' => 'Random Forest'];

    public function index(EvaluationReport $report)
    {
        $dataset = Dataset::active();

        return view('training.index', [
            'dataset' => $dataset,
            'run' => $dataset?->latestRun(),
            'report' => $report->build(),
        ]);
    }

    public function store(Request $request)
    {
        $algo = $request->input('algorithm');
        $rules = ['algorithm' => ['required', 'in:lr,rf']];
        $messages = ['algorithm.*' => 'Pilih algoritma Logistic Regression atau Random Forest.'];
        if ($algo === 'lr') {
            $rules += ['C' => ['required', 'numeric', 'gt:0', 'max:1000'], 'max_iter' => ['required', 'integer', 'between:100,10000']];
            $messages += [
                'C.*' => 'C harus berupa angka lebih dari 0 dan paling besar 1000.',
                'max_iter.*' => 'max_iter harus bilangan bulat antara 100 dan 10000.',
            ];
        } elseif ($algo === 'rf') {
            $rules += [
                'n_estimators' => ['required', 'integer', 'between:1,1000'],
                'max_depth' => ['nullable', 'integer', 'between:1,100'],
                'max_features' => ['required', 'in:sqrt,log2'],
            ];
            $messages += [
                'n_estimators.*' => 'n_estimators harus bilangan bulat antara 1 dan 1000.',
                'max_depth.*' => 'max_depth harus bilangan bulat antara 1 dan 100, atau dikosongkan (pohon tumbuh penuh).',
                'max_features.*' => 'max_features harus sqrt atau log2.',
            ];
        }
        $data = $request->validate($rules, $messages);

        $dataset = Dataset::active();
        $run = $dataset?->latestRun();
        if (! $dataset || ! $run) {
            return back()->withInput()->with('error', 'Jalankan preprocessing terlebih dahulu. '.(! $dataset
                ? 'Belum ada dataset terpilih.'
                : 'Dataset '.$dataset->file_name.' belum diproses di halaman Preprocessing.'));
        }

        $smote = $run->usesSmote();
        $code = ['lr' => $smote ? 'S2' : 'S1', 'rf' => $smote ? 'S4' : 'S3'][$algo];
        $params = collect($data)->except('algorithm')->map(fn ($v) => $v ?? 'None')->map(fn ($v, $k) => "$k = $v")->implode('; ');

        return back()->withInput()->with('info',
            'Konfigurasi valid: '.self::ALGORITHMS[$algo].' '.($smote ? 'dengan' : 'tanpa')." SMOTE (skenario $code), $params; random_state = 42.\n".
            'Pelatihan sungguhan dijalankan oleh layanan Python (FastAPI) yang belum terpasang pada tahap ini, sehingga model belum dilatih ulang. Hasil di bawah adalah hasil notebook.');
    }
}
