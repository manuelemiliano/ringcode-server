<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->validateCsrfTokens(except: [
            'sso/webhook/inbound',
        ]);
        
        // CONFIGURACIÓN DE PROXIES DE CONFIANZA
        $trustedProxies = env('TRUST_PROXIES', null);
        
        if ($trustedProxies) {
            // Si es '*', confiar en todos
            if ($trustedProxies === '*') {
                $middleware->trustProxies(at: '*');
            } else {
                // Convertir string separado por comas en array
                $proxiesArray = array_map('trim', explode(',', $trustedProxies));
                $middleware->trustProxies(at: $proxiesArray);
            }
        }

        // Configurar headers de confianza
        $trustHeaders = match(env('TRUST_PROXY_HEADERS', 'all')) {
            'all' => Request::HEADER_X_FORWARDED_FOR |
                     Request::HEADER_X_FORWARDED_HOST |
                     Request::HEADER_X_FORWARDED_PORT |
                     Request::HEADER_X_FORWARDED_PROTO |
                     Request::HEADER_X_FORWARDED_PREFIX,
            'aws_elb' => Request::HEADER_X_FORWARDED_AWS_ELB,
            'for_only' => Request::HEADER_X_FORWARDED_FOR,
            default => Request::HEADER_X_FORWARDED_FOR |
                       Request::HEADER_X_FORWARDED_HOST |
                       Request::HEADER_X_FORWARDED_PORT |
                       Request::HEADER_X_FORWARDED_PROTO |
                       Request::HEADER_X_FORWARDED_PREFIX,
        };

        $middleware->trustProxies(headers: $trustHeaders); 

        $middleware->alias([
            'no-cache' => \App\Http\Middleware\PreventBackHistory::class,
            'auditar' => \App\Http\Middleware\AuditMiddleware::class,
            'check.session' => \App\Http\Middleware\CheckActiveSession::class,
            'session.lock' => \App\Http\Middleware\CheckSessionLock::class,
            'password.force' => \App\Http\Middleware\CheckForcedPasswordChange::class,
            'password.expired' => \App\Http\Middleware\CheckPasswordExpiration::class,
            'legal.check' => \App\Http\Middleware\CheckPendingDocuments::class,
            '2fa.check' => \App\Http\Middleware\CheckTwoFactor::class,
            'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        ]);

        // AGREGAR AL GRUPO GLOBAL (Se ejecuta siempre)
        $middleware->prepend(\App\Http\Middleware\CorrelationIdMiddleware::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->web(append: [
            \App\Http\Middleware\CheckSystemMaintenance::class,
            \App\Http\Middleware\CheckPendingDocuments::class,
            \App\Http\Middleware\UserTimezoneMiddleware::class,
        ]);

        // Esto le dice al middleware 'guest':
        // "Si ya está logueado, mándalo a esta ruta"
        $middleware->redirectUsersTo(fn () => route('administracion.index'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // INTERCEPTOR DE ERROR 419 (Token Expirado)
        $exceptions->render(function (TokenMismatchException $e, Request $request) {

            // 1. Si la petición es AJAX (API/DataTables), devolvemos JSON
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'La sesión ha expirado. Recargue la página.',
                    'error' => 'csrf_token_expired',
                ], 419);
            }

            // 2. Si es una petición Web normal (Formulario de Login)
            return redirect()
                ->route('login')
                ->with('warning', 'La página expiró por inactividad. Por favor, ingrese sus credenciales nuevamente.');
        });
    })->create();
