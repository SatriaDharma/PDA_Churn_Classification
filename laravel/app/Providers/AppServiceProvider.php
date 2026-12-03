<?php

namespace App\Providers;

use App\Services\Prediction\ChurnPredictor;
use App\Services\Prediction\FastApiPredictor;
use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Inferensi dilakukan layanan ML (FastAPI); controller hanya bergantung pada kontrak ChurnPredictor.
        $this->app->singleton(ChurnPredictor::class, FastApiPredictor::class);
    }

    public function boot(): void
    {
        Carbon::setLocale('id');
        Paginator::defaultView('partials.pagination');
    }
}
