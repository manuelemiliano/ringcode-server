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
        // 1. UI: Para que Metronic sepa qué menú activar (LO QUE YA TENÍAS)
        View::composer('*', function ($view) {
            $view->with('currentRoute', Route::currentRouteName());
        });

        // 2. EVENTOS: Para el Log de Sesiones (Login/Logout)
        //Event::subscribe(LoginEventSubscriber::class);

        // 3. SEGURIDAD: Para los Permisos RBAC (@can)
        Gate::before(function ($user, $ability) {
            if (method_exists($user, 'hasPermission')) {
                return $user->hasPermission($ability) ?: null;
            }
        });

        // COMPARTIR CONFIGURACIÓN GLOBAL CON TODAS LAS VISTAS
        // Usamos 'boot' para asegurarnos de que la DB esté lista.
        // Envolvemos en try/catch o check de tabla para no romper 'php artisan migrate' en instalación fresca.
        
        if (Schema::hasTable('configuracion_sistema')) {
            $globalConfig = Cache::remember('global_site_config', 3600, function () {
                return ConfiguracionSistema::all()->pluck('valor', 'clave')->toArray();
            });

            View::share('config', $globalConfig);
        }

        Paginator::useTailwind();
        //Paginator::useBootstrapFive(); // Si Metronic usa Bootstrap 5

        
    }
}
