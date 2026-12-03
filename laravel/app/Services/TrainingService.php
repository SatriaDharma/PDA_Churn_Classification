<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\MlModel;
use App\Models\PreprocessingRun;
use App\Models\TrainingJob;
use App\Services\Ml\MlServiceClient;
use App\Services\Ml\MlServiceException;
use Illuminate\Support\Facades\DB;

/**
 * Siklus pelatihan: mulai job di layanan ML, pantau status (dipolling halaman Training),
 * lalu impor hasil keempat skenario ke ml_models dan evaluations setelah selesai.
 */
class TrainingService
{
    public function __construct(private MlServiceClient $ml)
    {
    }

    /** @throws MlServiceException */
    public function start(PreprocessingRun $run, array $params): TrainingJob
    {
        if (! $run->artifact_id) {
            throw new MlServiceException('Preprocessing ini tidak memiliki artefak di layanan ML. Jalankan preprocessing ulang.');
        }
        $active = TrainingJob::where('status', 'running')->orderByDesc('tj_id')->first();
        if ($active) {
            $active = $this->refresh($active);
            if ($active->isRunning()) {
                throw new MlServiceException('Masih ada pelatihan yang berjalan. Tunggu selesai atau batalkan lebih dulu.', 409);
            }
        }

        $jobId = $this->ml->startTraining($run->artifact_id, $params);

        return TrainingJob::create([
            'prep_id' => $run->prep_id,
            'job_id' => $jobId,
            'params' => $params,
            'status' => 'running',
            'stage' => 'Menunggu proses dimulai',
            'progress' => ['done' => 0, 'total' => 4 * $params['n_iter'] + 4],
        ]);
    }

    /**
     * Menyelaraskan status job dengan layanan ML dan mengimpor hasil bila sudah selesai.
     *
     * @throws MlServiceException jika layanan ML tidak terjangkau (status lokal dibiarkan apa adanya)
     */
    public function refresh(TrainingJob $job): TrainingJob
    {
        $needsImport = $job->status === 'finished' && ! $job->result_imported;
        if (! $job->isRunning() && ! $needsImport) {
            return $job;
        }
        if ($job->isRunning()) {
            try {
                $s = $this->ml->job($job->job_id);
            } catch (MlServiceException $e) {
                if ($e->isNotFound()) {
                    $job->update(['status' => 'failed', 'stage' => 'Gagal', 'finished_at' => now(),
                        'message' => 'Job tidak ditemukan di layanan ML (penyimpanan layanan ML dihapus atau diganti).']);

                    return $job;
                }
                throw $e;
            }
            $job->update([
                'status' => $s['status'],
                'stage' => $s['stage'] ?? null,
                'progress' => $s['progress'] ?? null,
                'message' => $s['message'] ?? null,
                'elapsed_seconds' => $s['elapsed_seconds'] ?? null,
                'finished_at' => ! empty($s['finished_at']) ? \Carbon\Carbon::parse($s['finished_at']) : null,
            ]);
        }
        if ($job->status === 'finished' && ! $job->result_imported) {
            $this->import($job);
        }

        return $job->refresh();
    }

    /** Menyelesaikan job yang masih berjalan atau belum diimpor; galat koneksi diabaikan (dicoba lagi pada akses berikutnya). */
    public function syncPending(): ?TrainingJob
    {
        $job = TrainingJob::where('status', 'running')
            ->orWhere(fn ($q) => $q->where('status', 'finished')->where('result_imported', false))
            ->orderByDesc('tj_id')->first();
        if (! $job) {
            return null;
        }
        try {
            return $this->refresh($job);
        } catch (MlServiceException) {
            return $job;
        }
    }

    /** @throws MlServiceException */
    public function cancel(TrainingJob $job): TrainingJob
    {
        if ($job->isRunning()) {
            $s = $this->ml->cancel($job->job_id);
            $job->update([
                'status' => $s['status'],
                'stage' => $s['stage'] ?? 'Dibatalkan',
                'message' => $s['message'] ?? null,
                'elapsed_seconds' => $s['elapsed_seconds'] ?? null,
                'finished_at' => now(),
            ]);
        }

        return $job->refresh();
    }

    /** Memasukkan hasil job ke ml_models (4 baris) dan evaluations (4 baris). Aman dipanggil ulang. */
    public function import(TrainingJob $job): void
    {
        $r = $this->ml->result($job->job_id);

        DB::transaction(function () use ($job, $r) {
            $locked = TrainingJob::whereKey($job->tj_id)->lockForUpdate()->first();
            if ($locked->result_imported) {
                return;
            }
            $active = $r['model_aktif'] ?? null;
            if ($active) {
                MlModel::where('is_best', true)->update(['is_best' => false]);
            }
            MlModel::where('job_id', $job->job_id)->delete();

            foreach ($r['scenarios'] as $sid => $s) {
                $model = MlModel::create([
                    'prep_id' => $job->prep_id,
                    'job_id' => $job->job_id,
                    'algorithm' => $s['algorithm'],
                    'hyperparameters' => $s['hyperparameters'] + ['threshold' => $r['threshold'], 'random_state' => $r['seed']],
                    'model_path' => $s['model_path'] ?? null,
                    'scenario' => $sid,
                    'is_best' => $sid === $active,
                    'eligibility' => $s['status'] === 'Layak' ? 'layak' : 'tidak_layak',
                    'is_equivalent' => (bool) $s['setara'],
                    'cv_scores' => $s['cv'],
                    'training_seconds' => round($s['tuning_seconds'] + $s['final_seconds'], 2),
                    'trained_at' => now(),
                ]);
                $t = $s['test'];
                Evaluation::create([
                    'model_id' => $model->model_id,
                    'accuracy' => $t['accuracy'],
                    'precision_score' => $t['precision'],
                    'recall' => $t['recall'],
                    'f1_score' => $t['f1'],
                    'roc_auc' => $t['roc_auc'],
                    'confusion_matrix' => ['TP' => $t['tp'], 'FN' => $t['fn'], 'FP' => $t['fp'], 'TN' => $t['tn']],
                    'roc_curve' => $s['roc_curve'],
                    'f1_train' => $s['train']['f1'],
                    'feature_scores' => $s['feature_scores'],
                ]);
            }

            $locked->update([
                'result_imported' => true,
                'selection' => [
                    'model_aktif' => $active,
                    'baseline_f1' => $r['baseline_f1'],
                    'f1_teratas' => $r['f1_teratas'],
                    'se' => $r['se'],
                    'batas_setara' => $r['batas_setara'],
                    'k_fold' => $r['k_fold'],
                    'n_iter' => $r['n_iter'],
                    'n_train' => $r['n_train'],
                    'n_test' => $r['n_test'],
                    'n_features' => $r['n_features'],
                    'total_seconds' => $r['total_seconds'],
                ],
            ]);
        });
    }
}
