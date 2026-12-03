<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_records', function (Blueprint $table) {
            $table->id('record_id');
            $table->foreignId('dataset_id')->constrained('datasets', 'dataset_id')->cascadeOnDelete();
            $table->integer('customer_id')->nullable();
            $table->integer('vintage')->nullable();
            $table->integer('age')->nullable();
            $table->string('gender', 20)->nullable();
            $table->double('dependents')->nullable();
            $table->string('occupation', 30)->nullable();
            $table->double('city')->nullable();
            $table->integer('customer_nw_category')->nullable();
            $table->integer('branch_code')->nullable();
            $table->double('current_balance')->nullable();
            $table->double('previous_month_end_balance')->nullable();
            $table->double('average_monthly_balance_prevQ')->nullable();
            $table->double('average_monthly_balance_prevQ2')->nullable();
            $table->double('current_month_credit')->nullable();
            $table->double('previous_month_credit')->nullable();
            $table->double('current_month_debit')->nullable();
            $table->double('previous_month_debit')->nullable();
            $table->double('current_month_balance')->nullable();
            $table->double('previous_month_balance')->nullable();
            $table->date('last_transaction')->nullable();
            $table->tinyInteger('churn')->nullable();
            $table->index(['dataset_id', 'churn']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_records');
    }
};
