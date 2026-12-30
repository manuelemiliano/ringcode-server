<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Rest\CatalogoRestController;
use App\Http\Controllers\Api\Soap\CatalogoSoapController;
use App\Http\Controllers\Api\V1\CallController;
use App\Http\Controllers\Api\V1\DoorbellController;
use App\Http\Controllers\Api\V1\DoorbellMemberController;
use App\Http\Controllers\Api\V1\DoorbellUnitController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\PublicCallController;
use App\Http\Controllers\Api\V1\PublicQrController;
use App\Http\Controllers\Api\V1\RingCodeAuthController;
use Illuminate\Support\Facades\Route;

/*
|=============================================================================
| API ROUTES — RingCode & Framework Base (/api/v1)
| Arquitectura: Stateless / Bearer Token (Laravel Sanctum) + Reverb + Horizon
|=============================================================================
*/

// =============================================================================
// BLOQUE 1 — RUTAS PÚBLICAS DE RINGCODE (/api/v1)
// =============================================================================
Route::prefix('v1')->group(function () {

    // ── A. Autenticación por correo y recuperación ────────────────────────────
    Route::prefix('auth')->name('api.v1.auth.')->group(function () {
        Route::post('register', [RingCodeAuthController::class, 'register'])
            ->middleware('throttle:ringcode-auth-email')
            ->name('register');

        Route::post('verify-email', [RingCodeAuthController::class, 'verifyEmail'])
            ->middleware('throttle:30,1')
            ->name('verify-email');

        Route::post('resend-verification', [RingCodeAuthController::class, 'resendVerification'])
            ->middleware('throttle:ringcode-auth-email')
            ->name('resend-verification');

        Route::post('login', [RingCodeAuthController::class, 'login'])
            ->middleware('throttle:30,1')
            ->name('login');

        Route::post('forgot-password', [RingCodeAuthController::class, 'forgotPassword'])
            ->middleware('throttle:ringcode-auth-email')
            ->name('forgot-password');

        Route::post('reset-password', [RingCodeAuthController::class, 'resetPassword'])
            ->middleware('throttle:20,1')
            ->name('reset-password');
    });

    // ── F. Endpoints Públicos (Visitante: Chrome o Modo Visitante App) ────────
    Route::prefix('public')->name('api.v1.public.')->middleware('throttle:ringcode-public')->group(function () {
        Route::get('qr/{qr_hash}', [PublicQrController::class, 'show'])
            ->name('qr.show');

        Route::post('calls/initiate', [PublicCallController::class, 'initiate'])
            ->middleware('throttle:ringcode-public-call-initiate')
            ->name('calls.initiate');

        Route::post('calls/{call_uuid}/signal', [PublicCallController::class, 'signal'])
            ->whereUuid('call_uuid')
            ->name('calls.signal');

        Route::post('calls/{call_uuid}/cancel', [PublicCallController::class, 'cancel'])
            ->whereUuid('call_uuid')
            ->name('calls.cancel');
    });

    // ── Health Check ──────────────────────────────────────────────────────────
    Route::get('health', fn () => response()->json([
        'success' => true,
        'code' => 200,
        'message' => 'API operativa.',
        'data' => [
            'app' => config('app.name'),
            'version' => 'v1',
            'env' => config('app.env'),
        ],
    ]))->name('api.v1.health');
});

// =============================================================================
// BLOQUE 2 — RUTAS PROTEGIDAS (Bearer Token Sanctum)
// =============================================================================
Route::prefix('v1')
    ->middleware(['auth:sanctum', 'auditar:api_rest'])
    ->group(function () {

        // ── A. Sesión, Perfil y Token FCM ─────────────────────────────────────
        Route::prefix('auth')->name('api.v1.auth.')->group(function () {
            Route::post('logout', [RingCodeAuthController::class, 'logout'])->name('logout');
            Route::get('me', [AuthController::class, 'me'])->name('me');
            Route::post('logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');
        });

        Route::prefix('user')->name('api.v1.user.')->group(function () {
            Route::put('fcm-token', [RingCodeAuthController::class, 'updateFcmToken'])
                ->middleware('can:ringcode.devices.manage')
                ->name('fcm-token');
            Route::get('profile', [RingCodeAuthController::class, 'profile'])->name('profile');
        });

        // ── B. Gestión de Timbres, QR, Geovalla y Pausa ───────────────────────
        Route::prefix('doorbells')->name('api.v1.doorbells.')->group(function () {
            Route::get('/', [DoorbellController::class, 'index'])
                ->middleware('can:ringcode.doorbells.view')
                ->name('index');
            Route::post('/', [DoorbellController::class, 'store'])
                ->middleware('can:ringcode.doorbells.manage')
                ->name('store');
            Route::get('{uuid}', [DoorbellController::class, 'show'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.view')
                ->name('show');
            Route::put('{uuid}', [DoorbellController::class, 'update'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('update');
            Route::delete('{uuid}', [DoorbellController::class, 'destroy'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('destroy');

            Route::post('{uuid}/pause', [DoorbellController::class, 'pause'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('pause');
            Route::delete('{uuid}/pause', [DoorbellController::class, 'resume'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('resume');
            Route::get('{uuid}/qr', [DoorbellController::class, 'qrSvg'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.view')
                ->name('qr');

            // ── C. Condominios (Unidades Interiores) ──────────────────────────
            Route::get('{uuid}/units', [DoorbellUnitController::class, 'index'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.view')
                ->name('units.index');
            Route::post('{uuid}/units', [DoorbellUnitController::class, 'store'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('units.store');
            Route::delete('{uuid}/units/{unit_uuid}', [DoorbellUnitController::class, 'destroy'])
                ->whereUuid('uuid')
                ->whereUuid('unit_uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('units.destroy');

            // ── D. Miembros de Timbre ─────────────────────────────────────────
            Route::get('{uuid}/members', [DoorbellMemberController::class, 'index'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.members.manage')
                ->name('members.index');
            Route::post('{uuid}/members/invite-email', [DoorbellMemberController::class, 'inviteEmail'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.members.manage')
                ->name('members.invite-email');
            Route::post('{uuid}/members/invite-code', [DoorbellMemberController::class, 'inviteCode'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.members.manage')
                ->name('members.invite-code');
            Route::delete('{uuid}/members/{user_id}', [DoorbellMemberController::class, 'destroy'])
                ->whereUuid('uuid')
                ->whereNumber('user_id')
                ->middleware('can:ringcode.members.manage')
                ->name('members.destroy');

            // ── E. Historial de Llamadas del Timbre ───────────────────────────
            Route::get('{uuid}/logs', [CallController::class, 'logs'])
                ->whereUuid('uuid')
                ->middleware('can:ringcode.calls.manage')
                ->name('logs');
        });

        // ── D. Invitaciones Recibidas y Canje de Código ───────────────────────
        Route::prefix('invitations')
            ->name('api.v1.invitations.')
            ->middleware('can:ringcode.invitations.manage')
            ->group(function () {
                Route::get('/', [InvitationController::class, 'index'])->name('index');
                Route::post('redeem-code', [InvitationController::class, 'redeemCode'])->name('redeem-code');
                Route::post('{id}/accept', [InvitationController::class, 'accept'])->whereNumber('id')->name('accept');
                Route::post('{id}/reject', [InvitationController::class, 'reject'])->whereNumber('id')->name('reject');
            });

        // ── E. Llamadas y Señalización WebRTC (Residente) ─────────────────────
        Route::prefix('calls')
            ->name('api.v1.calls.')
            ->middleware('can:ringcode.calls.manage')
            ->group(function () {
                Route::get('ice-servers', [CallController::class, 'iceServers'])->name('ice-servers');
                Route::post('{call_uuid}/answer', [CallController::class, 'answer'])->whereUuid('call_uuid')->name('answer');
                Route::post('{call_uuid}/reject', [CallController::class, 'reject'])->whereUuid('call_uuid')->name('reject');
                Route::post('{call_uuid}/signal', [CallController::class, 'signal'])->whereUuid('call_uuid')->name('signal');
                Route::post('{call_uuid}/end', [CallController::class, 'end'])->whereUuid('call_uuid')->name('end');
                Route::get('{call_uuid}/snapshot', [CallController::class, 'snapshot'])->whereUuid('call_uuid')->name('snapshot');
            });

        // ── Catálogos (REST) — Rutas existentes del sistema ───────────────────
        Route::get('catalogos/{slug}', [CatalogoRestController::class, 'index'])
            ->name('api.v1.catalogos.index');
    });

// =============================================================================
// BLOQUE 3 — API SOAP (Híbrida — Legado)
// =============================================================================
Route::prefix('soap')->group(function () {
    Route::get('/catalogos', [CatalogoSoapController::class, 'wsdl'])
        ->name('api.soap.wsdl');

    Route::post('/catalogos', [CatalogoSoapController::class, 'handle'])
        ->middleware(['auth:sanctum', 'auditar:api_soap'])
        ->name('api.soap.endpoint');
});
