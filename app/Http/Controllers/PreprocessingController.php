<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Models\PreprocessingRun;
use App\Services\PreprocessingService;
use Illuminate\Http\Request;

class PreprocessingController extends Controller
{
    public function index()
    {
        $dataset = Dataset::active();
        $run = $dataset?->latestRun();
        $reference = $run ? null : PreprocessingRun::where('source', 'notebook')->where('imbalance_method', 'smote')->first();

        return view('preprocessing.index', [
            'dataset' => $dataset,
            'run' => $run ?? $reference,
            'isReference' => ! $run,
            'stages' => PreprocessingService::STAGES,
        ]);
    }

    public function store(Request $request, PreprocessingService $service)
    {
        $dataset = Dataset::active();
        if (! $dataset) {
            return back()->with('error', 'Pilih dataset terlebih dahulu. Buka halaman Dataset, lalu unggah atau pilih dataset yang akan diproses.');
        }
        $run = $service->run($dataset, $request->boolean('smote'));

        return redirect()->route('preprocessing.index')->with('success',
            'Preprocessing '.$dataset->file_name.' selesai '.($run->usesSmote() ? 'dengan' : 'tanpa').' SMOTE. Konfigurasi dan artefak tercatat di preprocessing_runs (ID '.$run->prep_id.').');
    }
}
