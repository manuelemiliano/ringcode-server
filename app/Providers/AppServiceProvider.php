<?php

namespace App\Providers;

use App\Models\ConfiguracionSistema;
use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        // 1. UI Composer (Menú lateral)
        try {
            View::composer('*', function ($view) {
                $view->with('currentRoute', Route::currentRouteName());
            });
        } catch (\Throwable $e) {
        }

        // 2. CONFIGURACIÓN GLOBAL
        try {
            if (Schema::hasTable('configuracion_sistema')) {
                /** @var array<string, mixed> $globalConfig */
                $globalConfig = Cache::remember('global_site_config', 3600, function () {
                    return ConfiguracionSistema::all()->pluck('valor', 'clave')->toArray();
                });
                View::share('config', $globalConfig);
            } else {
                View::share('config', []);
            }
        } catch (\Throwable $e) {
            View::share('config', []);
        }

        // 3. SEGURIDAD (Gates)
        try {
            Gate::before(function (mixed $user, string $ability) {
                if ($user instanceof Usuario) {
                    return $user->hasPermission($ability) ?: null;
                }
                return null;
            });
        } catch (\Throwable $e) {
        }
    }
}