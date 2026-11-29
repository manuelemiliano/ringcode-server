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
use Illuminate\Support\Facades\URL;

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
        // 0. Forzar esquema HTTPS cuando APP_URL usa https:// (p. ej. detrás de Cloudflare en HTTP)
        $appUrl = config('app.url');
        if (is_string($appUrl) && str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        // 1. UI Composer (Menú lateral)
        try {
            View::composer('*', function ($view) {
                /** @var \Illuminate\View\View $view */
                $view->with('currentRoute', Route::currentRouteName());
            });
        } catch (\Throwable $e) {
            // Silencio intencional durante migraciones/setup
        }

        // 2. CONFIGURACIÓN GLOBAL
        try {
            if (Schema::hasTable('configuracion_sistema')) {
                /** @var array<string, mixed> $globalConfig */
                $globalConfig = Cache::remember('global_site_config', 3600, function () {
                    /** @var \Illuminate\Database\Eloquent\Collection<int, ConfiguracionSistema> $allConfig */
                    $allConfig = ConfiguracionSistema::all();
                    return $allConfig->pluck('valor', 'clave')->toArray();
                });
                View::share('config', $globalConfig);
            } else {
                View::share('config', []);
            }
        } catch (\Throwable $e) {
            View::share('config', []);
        }

        // 3. SEGURIDAD (Gates) - Código Limpio Nivel 8
        Gate::before(function (mixed $user, string $ability) {
            
            // Al verificar la instancia, Larastan sabe automáticamente que $user es App\Models\Usuario
            // y, gracias a tus correcciones anteriores, sabe que tiene el método hasPermission.
            if ($user instanceof \App\Models\Usuario) {
                return $user->hasPermission($ability) ?: null;
            }
            
            return null;
        });
    }
}
