<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;  // <-- Importante
use Illuminate\Support\Facades\Route; // <-- Importante

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Esto crea la variable $currentRoute para TODAS las vistas automáticamente
        View::composer('*', function ($view) {
            $view->with('currentRoute', Route::currentRouteName());
        });
    }
}
