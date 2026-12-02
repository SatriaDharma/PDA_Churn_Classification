<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preprocessing_runs', function (Blueprint $table) {
            $table->id('prep_id');
            // Nullable: run hasil notebook (sebelum dataset diunggah ke sistem) tidak terikat dataset.
            $table->foreignId('dataset_id')->nullable()->constrained('datasets', 'dataset_id')->nullOnDelete();
            $table->date('reference_date');
            $table->double('test_size');
            $table->integer('random_state');
            $table->string('imbalance_method', 20)->comment('none atau smote');
            $table->json('median_values');
            $table->string('scaler_path')->nullable();
            $table->json('feature_columns');
            // Tambahan di luar ERD (disebut di Tabel 3.9): nilai pengganti days_since_last_transaction.
            $table->integer('max_days');
            // Tambahan di luar ERD: ringkasan hasil per tahap untuk halaman Preprocessing.
            $table->json('stage_results')->nullable();
            $table->string('source', 20)->default('sistem')->comment('notebook atau sistem');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preprocessing_runs');
    }
};
