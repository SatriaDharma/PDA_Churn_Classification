<?php

namespace App\Providers;

use App\Services\Prediction\ChurnPredictor;
use App\Services\Prediction\PhpForestPredictor;
use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Ganti ke implementasi FastAPI pada tahap integrasi layanan Python.
        $this->app->singleton(ChurnPredictor::class, PhpForestPredictor::class);
    }

    public function boot(): void
    {
        Carbon::setLocale('id');
        Paginator::defaultView('partials.pagination');
    }
}
