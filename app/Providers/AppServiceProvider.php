<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;  // <-- Importante
use Illuminate\Support\Facades\Route; // <-- Importante

use Illuminate\Support\Facades\Event; // <--- 1. Importar Event
use App\Listeners\LoginEventSubscriber; // <--- 2. Importar tu Listener

use Illuminate\Support\Facades\Gate; // <--- 1. IMPORTAR GATE
use App\Models\Usuario; // <--- 2. IMPORTAR TU MODELO (Si usas tipado estricto)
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

        Paginator::useTailwind();
        //Paginator::useBootstrapFive(); // Si Metronic usa Bootstrap 5

        
    }
}
