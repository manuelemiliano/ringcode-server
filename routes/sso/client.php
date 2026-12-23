<?php

use App\Http\Controllers\Sso\SsoClientController;
use Illuminate\Support\Facades\Route;

/**
 * routes/sso/client.php — Rutas del Aplicativo Cliente
 * ──────────────────────────────────────────────────────
 * Se instala en cada aplicativo cliente (AUTH_MODE=remote).
 * NO existe en el SSO Central.
 *
 * Se carga condicionalmente desde routes/web.php:
 *
 *   if (config('sso.mode') === 'remote') {
 *       require __DIR__.'/sso/client.php';
 *   }
 *
 * Separación de rutas por responsabilidad:
 *   /auth/sso/*  → flujo OAuth (inicia, recibe callback, cierra sesión)
 *   /sso/*       → endpoints expuestos AL SSO (catálogo de roles)
 */

// ── FLUJO OAUTH — LADO CLIENTE ────────────────────────────────────────────────

Route::prefix('auth/sso')->name('sso.client.')->group(function () {

    Route::get('/error', function () {
        return view('sso.error');
    })->name('error')->middleware('guest');

    /**
     * GET /auth/sso/login
     *
     * Inicia el flujo OAuth. Genera el state CSRF y redirige al SSO.
     * Es el equivalente del /login local pero para el modo SSO.
     * No requiere autenticación — es el punto de entrada.
     */
    Route::get('/login', [SsoClientController::class, 'login'])
        ->name('login')
        ->middleware('guest');

    /**
     * GET /auth/sso/callback
     *
     * Recibe el authorization_code del SSO tras autenticación exitosa.
     * Canjea el code por token, obtiene userinfo y establece sesión local.
     * No requiere autenticación — viene del redirect del SSO.
     */
    Route::get('/callback', [SsoClientController::class, 'callback'])
        ->name('callback')
        ->middleware('guest');

    /**
     * POST /auth/sso/logout
     *
     * Cierra la sesión en el aplicativo y notifica al SSO.
     * Body: { "type": "local" | "global" }
     *   local  → solo este aplicativo
     *   global → todos los aplicativos del usuario
     */
    Route::post('/logout', [SsoClientController::class, 'logout'])
        ->name('logout');

    /**
     * GET /auth/sso/logged-out
     *
     * Vista neutra tras cierre de sesión local o expulsión remota.
     * Sin middleware auth para evitar bucles de redirección hacia el SSO.
     */
    Route::get('/logged-out', [SsoClientController::class, 'loggedOut'])
        ->name('logged_out');
});

// ── ENDPOINTS EXPUESTOS AL SSO (sincronización de roles) ──────────────────────

Route::prefix('sso')->name('sso.')->group(function () {

    /**
     * GET /sso/roles
     *
     * Catálogo completo de roles del aplicativo.
     * El SSO lo consulta al sincronizar (job RefreshAppRoles).
     * Autenticación: header X-SSO-Key verificado contra config('sso.api_secret').
     *
     * Solo accesible desde el SSO Central — no desde el navegador.
     */
    Route::get('/roles', [SsoClientController::class, 'roles'])
        ->name('roles');

    /**
     * GET /sso/roles/hash
     *
     * Hash SHA-256 del catálogo de roles actual.
     * El SSO lo consulta periódicamente (job CheckAppIntegrity)
     * para verificar si el catálogo cambió sin transferir el catálogo completo.
     *
     * Respuesta: { "hash": "sha256..." }
     */
    Route::get('/roles/hash', [SsoClientController::class, 'rolesHash'])
        ->name('roles.hash');

    /**
     * GET /sso/client/organigrama/hash
     *
     * Hash SHA-256 canónico del organigrama replicado en este cliente.
     * Autenticación: header X-SSO-Key verificado contra config('sso.api_secret').
     */
    Route::get('/client/organigrama/hash', [SsoClientController::class, 'organigramaHash'])
        ->name('client.organigrama.hash');

    /**
     * POST /sso/webhook/inbound
     *
     * Recibe webhooks del SSO Central.
     * Autenticación: firma HMAC-SHA256 en header X-SSO-Signature.
     * Sin middleware auth — el SSO no tiene sesión en el cliente.
     * Throttle: 60 requests por minuto por IP (protección básica).
     */
    Route::post('/webhook/inbound', [\App\Http\Controllers\Sso\SsoInboundWebhookController::class, 'handle'])
        ->name('webhook.inbound')
        ->middleware('throttle:60,1');
});
