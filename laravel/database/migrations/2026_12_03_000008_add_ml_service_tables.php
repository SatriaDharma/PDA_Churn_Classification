<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi layanan ML (FastAPI):
 *  - preprocessing_runs.artifact_id : ID artefak preprocessing di layanan ML
 *  - training_jobs                  : satu baris per pelatihan (status, parameter, ringkasan pemilihan model)
 *  - ml_models                      : job_id, kelayakan, hasil cross-validation per skenario
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preprocessing_runs', function (Blueprint $table) {
            $table->string('artifact_id', 40)->nullable()->after('dataset_id');
        });

        Schema::create('training_jobs', function (Blueprint $table) {
            $table->id('tj_id');
            $table->foreignId('prep_id')->constrained('preprocessing_runs', 'prep_id')->cascadeOnDelete();
            $table->string('job_id', 40)->unique()->comment('ID job di layanan ML');
            $table->json('params')->comment('Ruang pencarian hyperparameter yang diinput pengguna');
            $table->string('status', 20)->default('running')->comment('running, finished, failed, cancelled');
            $table->string('stage')->nullable();
            $table->json('progress')->nullable();
            $table->text('message')->nullable();
            $table->json('selection')->nullable()->comment('Ringkasan pemilihan model: baseline F1, batas setara, model aktif');
            $table->boolean('result_imported')->default(false);
            $table->double('elapsed_seconds')->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
        });

        Schema::table('ml_models', function (Blueprint $table) {
            $table->string('job_id', 40)->nullable()->after('prep_id')->index();
            $table->string('eligibility', 20)->nullable()->comment('layak atau tidak_layak (berdasarkan CV data latih)');
            $table->boolean('is_equivalent')->default(false)->comment('F1 CV dalam 1 SE dari model teratas');
            $table->json('cv_scores')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ml_models', function (Blueprint $table) {
            $table->dropColumn(['job_id', 'eligibility', 'is_equivalent', 'cv_scores']);
        });
        Schema::dropIfExists('training_jobs');
        Schema::table('preprocessing_runs', function (Blueprint $table) {
            $table->dropColumn('artifact_id');
        });
    }
};
