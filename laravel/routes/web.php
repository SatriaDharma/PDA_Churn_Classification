<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\PredictionController;
use App\Http\Controllers\PreprocessingController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\TrainingController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::redirect('/', '/dashboard');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Bersama: ekspor dan detail hasil prediksi (FR-12, TC-39–TC-41)
    Route::get('/hasil-prediksi/ekspor', [ResultController::class, 'export'])->name('results.export');
    Route::get('/hasil-prediksi/{prediction}', [ResultController::class, 'show'])->whereNumber('prediction')->name('results.show');

    // Prediksi churn (form manual dan CSV batch): semua pengguna yang login (Analis Data dan Manajer Bank)
    Route::get('/prediksi', [PredictionController::class, 'index'])->name('predictions.index');
    Route::post('/prediksi/manual', [PredictionController::class, 'manual'])->name('predictions.manual');
    Route::post('/prediksi/batch', [PredictionController::class, 'batch'])->name('predictions.batch');
    Route::get('/prediksi/template.csv', [PredictionController::class, 'template'])->name('predictions.template');
    Route::get('/prediksi/contoh-data-uji.csv', [PredictionController::class, 'sample'])->name('predictions.sample');

    // Analis Data (TC-01)
    Route::middleware('role:analis')->group(function () {
        Route::get('/dataset', [DatasetController::class, 'index'])->name('datasets.index');
        Route::post('/dataset', [DatasetController::class, 'store'])->name('datasets.store');
        Route::post('/dataset/{dataset}/pilih', [DatasetController::class, 'select'])->name('datasets.select');
        Route::delete('/dataset/{dataset}', [DatasetController::class, 'destroy'])->name('datasets.destroy');

        Route::get('/preprocessing', [PreprocessingController::class, 'index'])->name('preprocessing.index');
        Route::post('/preprocessing', [PreprocessingController::class, 'store'])->name('preprocessing.store');

        Route::get('/training', [TrainingController::class, 'index'])->name('training.index');
        Route::post('/training', [TrainingController::class, 'store'])->name('training.store');
        Route::get('/training/status', [TrainingController::class, 'status'])->name('training.status');
        Route::post('/training/batal', [TrainingController::class, 'cancel'])->name('training.cancel');

    });

    // Manajer Bank (TC-02, TC-29, TC-40)
    Route::middleware('role:manajer')->group(function () {
        Route::get('/evaluasi', EvaluationController::class)->name('evaluation.index');
        Route::get('/hasil-prediksi', [ResultController::class, 'index'])->name('results.index');
    });
});
