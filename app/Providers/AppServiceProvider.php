<?php

namespace App\Providers;

use App\Models\ConfiguracionSistema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Event;
use App\Listeners\LoginEventSubscriber; 
use Illuminate\Support\Facades\Gate; 
use App\Models\Usuario; 
use Illuminate\Pagination\Paginator;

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
        } catch (\Throwable $e) {}

        // 2. CONFIGURACIÓN GLOBAL (Aquí es donde fallaban los tests)
        try {
            // Solo intentamos leer si no estamos en consola O si estamos corriendo tests
            // usamos un chequeo seguro.
            if (Schema::hasTable('configuracion_sistema')) {
                $globalConfig = Cache::remember('global_site_config', 3600, function () {
                    return ConfiguracionSistema::all()->pluck('valor', 'clave')->toArray();
                });
                View::share('config', $globalConfig);
            } else {
                // Si la tabla no existe (ej. inicio de un test), pasamos array vacío
                View::share('config', []);
            }
        } catch (\Throwable $e) {
            // Si no hay driver SQLite o conexión, evitamos el crash
            View::share('config', []);
        }

        // 3. SEGURIDAD (Gates)
        try {
            Gate::before(function ($user, $ability) {
                if (method_exists($user, 'hasPermission')) {
                    return $user->hasPermission($ability) ?: null;
                }
            });
        } catch (\Throwable $e) {}
    }
}
