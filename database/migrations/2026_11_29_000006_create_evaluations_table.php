<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id('eval_id');
            $table->foreignId('model_id')->constrained('ml_models', 'model_id')->cascadeOnDelete();
            $table->double('accuracy');
            $table->double('precision_score');
            $table->double('recall');
            $table->double('f1_score');
            $table->double('roc_auc');
            $table->json('confusion_matrix');
            // Tambahan di luar ERD: bahan grafik ROC, pemeriksaan overfitting, dan kepentingan fitur.
            $table->json('roc_curve')->nullable();
            $table->double('f1_train')->nullable();
            $table->json('feature_scores')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluations');
    }
};
