<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Services\Ml\MlServiceClient;
use App\Services\Ml\MlServiceException;
use App\Services\PreprocessingService;

class PreprocessingController extends Controller
{
    public function index(MlServiceClient $ml)
    {
        $dataset = Dataset::active();

        return view('preprocessing.index', [
            'dataset' => $dataset,
            'run' => $dataset?->latestRun(),
            'stages' => PreprocessingService::STAGES,
            'mlOnline' => $ml->isOnline(),
        ]);
    }

    public function store(PreprocessingService $service)
    {
        $dataset = Dataset::active();
        if (! $dataset) {
            return back()->with('error', 'Pilih dataset terlebih dahulu. Buka halaman Dataset, lalu unggah atau pilih dataset yang akan diproses.');
        }
        set_time_limit(0); // SMOTE pada data latih penuh bisa melewati batas 30 detik bawaan PHP

        try {
            $run = $service->run($dataset);
        } catch (MlServiceException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('preprocessing.index')->with('success',
            'Preprocessing '.$dataset->file_name.' selesai dalam '.number_format($run->stage_results['elapsed_seconds'] ?? 0, 1, ',', '.').' detik. Ketujuh tahap dijalankan dan artefak tersimpan (ID '.$run->prep_id.').');
    }
}
