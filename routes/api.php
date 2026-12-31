<?php

use Illuminate\Support\Facades\Route;

// ─── Controladores de Auth ────────────────────────────────────────────────────
use App\Http\Controllers\Api\AuthController;

// ─── Controladores existentes del sistema ────────────────────────────────────
use App\Http\Controllers\Api\Rest\CatalogoRestController;
use App\Http\Controllers\Api\Soap\CatalogoSoapController;

/*
|=============================================================================
| API ROUTES — Mañutí v12
| Arquitectura: Stateless / Bearer Token / Sanctum
| Consumer: App Móvil Flutter
|=============================================================================
|
| ESTRUCTURA DE VERSIONES:
|   /api/v1/...  → Versión estable actual
|
| CONVENCIÓN DE RESPUESTA:
|   { success, code, message, data }
|
| GUARDS:
|   auth:sanctum → Bearer Token emitido por AuthController@login
|
*/

// =============================================================================
// BLOQUE 1 — RUTAS PÚBLICAS (sin autenticación)
// =============================================================================
// Solo los endpoints mínimos necesarios para iniciar sesión.
// NUNCA exponer lógica de negocio aquí.
// =============================================================================

Route::prefix('v1')->group(function () {

    // ── Autenticación ─────────────────────────────────────────────────────────
    Route::prefix('auth')->name('api.v1.auth.')->group(function () {

        /**
         * POST /api/v1/auth/login
         *
         * Body (JSON):
         *   { "login": "usuario_o_correo", "password": "...", "device_name": "Flutter App" }
         *
         * Respuesta 200:
         *   { success, code, message, data: { token, token_type, expires_at,
         *     flags, usuario: { id, uuid, usuario, nombre_completo, correo, roles } } }
         *
         * Respuesta 401: Credenciales inválidas o cuenta inactiva
         * Respuesta 422: Datos de entrada con formato incorrecto
         */
        Route::post('login', [AuthController::class, 'login'])
            ->name('login');

    });

    // ── Health Check (útil para monitoreo de la app Flutter) ──────────────────
    Route::get('health', fn () => response()->json([
        'success' => true,
        'code'    => 200,
        'message' => 'API operativa.',
        'data'    => [
            'app'     => config('app.name'),
            'version' => 'v1',
            'env'     => config('app.env'),
        ],
    ]))->name('api.v1.health');

});


// =============================================================================
// BLOQUE 2 — RUTAS PROTEGIDAS (requieren Bearer Token válido de Sanctum)
// =============================================================================
// Middleware 'auth:sanctum':
//   - Verifica el Bearer Token en el header Authorization
//   - Inyecta el Usuario autenticado en $request->user()
//   - Retorna 401 automáticamente si el token es inválido o fue revocado
//
// Middleware 'auditar:api_rest':
//   - Middleware existente del sistema que registra la actividad en auditoría
// =============================================================================

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'auditar:api_rest'])
    ->group(function () {

    // ── Auth: Gestión de sesión activa ────────────────────────────────────────

    Route::prefix('auth')->name('api.v1.auth.')->group(function () {

        /**
         * GET /api/v1/auth/me
         *
         * Retorna el perfil completo del usuario autenticado,
         * sus roles, permisos y abilities del token actual.
         * Útil para que Flutter refresque el estado del usuario.
         */
        Route::get('me', [AuthController::class, 'me'])
            ->name('me');

        /**
         * POST /api/v1/auth/logout
         *
         * Revoca el token del dispositivo actual.
         * No afecta otras sesiones abiertas en otros dispositivos.
         */
        Route::post('logout', [AuthController::class, 'logout'])
            ->name('logout');

        /**
         * POST /api/v1/auth/logout-all
         *
         * Revoca TODOS los tokens del usuario (cierre global de sesiones).
         * Recomendado tras un cambio de contraseña o detección de compromiso.
         */
        Route::post('logout-all', [AuthController::class, 'logoutAll'])
            ->name('logout-all');

    });

    // ── Catálogos (REST) — Rutas existentes del sistema ───────────────────────

    /**
     * GET /api/v1/catalogos/{slug}
     * Retorna los ítems de un catálogo por su slug.
     */
    Route::get('catalogos/{slug}', [CatalogoRestController::class, 'index'])
        ->name('api.v1.catalogos.index');

    // ─────────────────────────────────────────────────────────────────────────
    // ZONA DE EXPANSIÓN
    // Agrega aquí los nuevos módulos de la app Flutter siguiendo la convención:
    //
    // Route::apiResource('recurso', RecursoController::class);
    // Route::prefix('modulo')->name('api.v1.modulo.')->group(function() { ... });
    // ─────────────────────────────────────────────────────────────────────────

});


// =============================================================================
// BLOQUE 3 — API SOAP (Híbrida — Legado)
// =============================================================================
// Mantenida para compatibilidad con integraciones externas.
// No orientada a la app Flutter.
// =============================================================================

Route::prefix('soap')->group(function () {

    // WSDL público — El mapa del servicio debe ser accesible sin autenticación
    Route::get('/catalogos', [CatalogoSoapController::class, 'wsdl'])
        ->name('api.soap.wsdl');

    // Endpoint POST protegido con Sanctum + auditoría SOAP
    Route::post('/catalogos', [CatalogoSoapController::class, 'handle'])
        ->middleware(['auth:sanctum', 'auditar:api_soap'])
        ->name('api.soap.endpoint');

});
