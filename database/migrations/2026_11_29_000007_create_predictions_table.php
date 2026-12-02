<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('predictions', function (Blueprint $table) {
            $table->id('pred_id');
            $table->foreignId('model_id')->constrained('ml_models', 'model_id')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            // Di ERD bertipe int; dibuat string agar ID nasabah berawalan huruf/nol tetap utuh.
            $table->string('customer_id', 50)->nullable();
            $table->json('input_data');
            $table->tinyInteger('predicted_label');
            $table->double('churn_probability');
            // Tambahan di luar ERD: asal prediksi (form/csv) dan pengelompokan unggahan batch.
            $table->string('source', 10)->default('form');
            $table->string('batch_id', 40)->nullable()->index();
            $table->timestamp('predicted_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('predictions');
    }
};
