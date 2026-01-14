<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'no-cache' => \App\Http\Middleware\PreventBackHistory::class,
            'auditar' => \App\Http\Middleware\AuditMiddleware::class,
            'check.session' => \App\Http\Middleware\CheckActiveSession::class,
            'session.lock' => \App\Http\Middleware\CheckSessionLock::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\CheckSystemMaintenance::class,
        ]);

        // Esto le dice al middleware 'guest': 
        // "Si ya está logueado, mándalo a esta ruta"
        $middleware->redirectUsersTo(fn () => route('administracion.index'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
