<?php

namespace App\Http\Controllers;

use App\Models\Dataset;
use App\Models\TrainingJob;
use App\Services\EvaluationReport;
use App\Services\Ml\MlServiceClient;
use App\Services\Ml\MlServiceException;
use App\Services\TrainingParams;
use App\Services\TrainingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingController extends Controller
{
    public function index(TrainingService $training, EvaluationReport $report, MlServiceClient $ml)
    {
        $dataset = Dataset::active();
        $run = $dataset?->latestRun();
        $training->syncPending();
        $job = TrainingJob::latestOne();

        $form = TrainingParams::defaults();
        if ($job) {
            $form = TrainingParams::toForm($job->params);
        }

        return view('training.index', [
            'dataset' => $dataset,
            'run' => $run,
            'job' => $job,
            'form' => $form,
            'report' => $report->build(),
            'mlOnline' => $ml->isOnline(),
        ]);
    }

    public function store(Request $request, TrainingService $training)
    {
        $params = TrainingParams::fromRequest($request); // ValidationException → kembali ke form dengan pesan per isian

        $dataset = Dataset::active();
        $run = $dataset?->latestRun();
        if (! $dataset || ! $run) {
            return back()->withInput()->with('error', 'Jalankan preprocessing terlebih dahulu. '.(! $dataset
                ? 'Belum ada dataset terpilih.'
                : 'Dataset '.$dataset->file_name.' belum diproses di halaman Preprocessing.'));
        }

        try {
            $job = $training->start($run, $params);
        } catch (MlServiceException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('training.index')->with('success',
            'Pelatihan dimulai (job '.$job->job_id.'). Empat skenario akan dituning dengan random search '.$params['n_iter'].' kandidat dan cross-validation 5 lipatan. Halaman memantau status secara berkala.');
    }

    /** Dipolling oleh JavaScript halaman Training; mengimpor hasil begitu job selesai. */
    public function status(TrainingService $training): JsonResponse
    {
        $job = TrainingJob::latestOne();
        if (! $job) {
            return response()->json(['status' => 'none']);
        }
        try {
            $job = $training->refresh($job);
        } catch (MlServiceException $e) {
            return response()->json(['status' => $job->status, 'error' => $e->getMessage()], 503);
        }
        $p = $job->progress ?? [];

        return response()->json([
            'status' => $job->status,
            'imported' => $job->result_imported,
            'stage' => $job->stage,
            'message' => $job->message,
            'elapsed' => $job->elapsed_seconds,
            'done' => $p['done'] ?? 0,
            'total' => $p['total'] ?? 0,
            'scenario' => $p['scenario'] ?? null,
            'candidate' => $p['candidate'] ?? null,
            'n_candidates' => $p['n_candidates'] ?? null,
            'last_f1' => $p['last_f1'] ?? null,
        ]);
    }

    public function cancel(TrainingService $training)
    {
        $job = TrainingJob::where('status', 'running')->orderByDesc('tj_id')->first();
        if (! $job) {
            return back()->with('info', 'Tidak ada pelatihan yang sedang berjalan.');
        }
        try {
            $training->cancel($job);
        } catch (MlServiceException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('info', 'Pelatihan dibatalkan. Hasil pelatihan sebelumnya tetap dipakai sampai ada pelatihan baru yang selesai.');
    }
}
