<?php

namespace App\Providers;

use App\Services\Prediction\ChurnPredictor;
use App\Services\Prediction\FastApiPredictor;
use App\Services\Prediction\PhpForestPredictor;
use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // CHURN_PREDICTOR=fastapi (bawaan) memanggil layanan Python di folder api/;
        // CHURN_PREDICTOR=php memakai salinan hutan di storage/app/artefak tanpa Python.
        $this->app->singleton(ChurnPredictor::class, config('services.churn_api.driver') === 'php'
            ? PhpForestPredictor::class
            : FastApiPredictor::class);
    }

    public function boot(): void
    {
        Carbon::setLocale('id');
        Paginator::defaultView('partials.pagination');
    }
}
