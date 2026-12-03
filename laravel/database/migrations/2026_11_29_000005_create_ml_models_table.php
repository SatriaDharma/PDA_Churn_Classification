<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_models', function (Blueprint $table) {
            $table->id('model_id');
            $table->foreignId('prep_id')->constrained('preprocessing_runs', 'prep_id')->cascadeOnDelete();
            $table->string('algorithm', 40);
            $table->json('hyperparameters');
            $table->string('model_path')->nullable();
            // Tambahan di luar ERD: kode skenario (S1-S4) dan penanda model yang dipakai untuk prediksi.
            $table->string('scenario', 4)->nullable();
            $table->boolean('is_best')->default(false);
            $table->double('training_seconds')->nullable();
            $table->timestamp('trained_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_models');
    }
};
