<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use RingCode\Http\Controllers\Api\V1\BroadcastingAuthController;
use RingCode\Http\Controllers\PublicDoorbellWebController;
use RingCode\Http\Controllers\Web\BlockedCallerWebController;
use RingCode\Http\Controllers\Web\CallWebController;
use RingCode\Http\Controllers\Web\DeviceWebController;
use RingCode\Http\Controllers\Web\DoorbellWebController;
use RingCode\Http\Controllers\Web\InvitationWebController;

// Autenticación dual para Laravel Reverb (Sanctum Bearer + X-Visitor-Token + sesión Web)
Route::middleware(['web'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->match(['get', 'post'], '/broadcasting/auth', BroadcastingAuthController::class)
    ->name('ringcode.broadcasting.auth');

// Módulo Web Público para visitantes al escanear el código QR
$rawPrefix = config('ringcode.public_qr_prefix', 'q');
$qrPrefix = trim(is_string($rawPrefix) ? $rawPrefix : 'q', '/');
if ($qrPrefix === '') {
    $qrPrefix = 'q';
}

Route::middleware(['web', 'no-cache', 'throttle:ringcode-public'])
    ->get("/{$qrPrefix}/{qr_hash}", [PublicDoorbellWebController::class, 'show'])
    ->name('ringcode.public.qr');

// =============================================================================
// PANEL WEB DE RING CODE (Sección Ring Code debajo de Framework)
// =============================================================================
Route::middleware([
    'web',
    'auth',
    'no-cache',
    'auditar',
    'check.session',
    'password.force',
    'password.expired',
    'session.lock',
    '2fa.check',
])
    ->prefix('ringcode')
    ->name('ringcode.')
    ->group(function (): void {

        // ── Mis Timbres (CRUD, QR, Geovalla, Pausa, Miembros, Unidades) ──────
        Route::prefix('timbres')->name('doorbells.')->controller(DoorbellWebController::class)->group(function (): void {
            Route::get('/', 'index')
                ->middleware('can:ringcode.doorbells.view')
                ->name('index');
            Route::post('/', 'store')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('store');
            Route::get('{uuid}', 'show')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.view')
                ->name('show');
            Route::put('{uuid}', 'update')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('update');
            Route::delete('{uuid}', 'destroy')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('destroy');

            Route::post('{uuid}/pausa', 'pause')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('pause');
            Route::delete('{uuid}/pausa', 'resume')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('resume');
            Route::get('{uuid}/qr', 'qrDownload')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.view')
                ->name('qr');

            // Miembros / Usuarios vinculados al timbre
            Route::post('{uuid}/miembros/invitar-correo', 'inviteEmail')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.members.manage')
                ->name('members.invite-email');
            Route::post('{uuid}/miembros/codigo', 'generateInviteCode')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.members.manage')
                ->name('members.invite-code');
            Route::delete('{uuid}/miembros/{userId}', 'removeMember')
                ->whereUuid('uuid')
                ->whereNumber('userId')
                ->middleware('can:ringcode.members.manage')
                ->name('members.destroy');

            // Unidades interiores (solo condominios)
            Route::post('{uuid}/unidades', 'storeUnit')
                ->whereUuid('uuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('units.store');
            Route::delete('{uuid}/unidades/{unitUuid}', 'destroyUnit')
                ->whereUuid('uuid')
                ->whereUuid('unitUuid')
                ->middleware('can:ringcode.doorbells.manage')
                ->name('units.destroy');
        });

        // ── Invitaciones (Bandeja, Aceptar/Rechazar, Canje de código) ────────
        Route::prefix('invitaciones')
            ->name('invitations.')
            ->controller(InvitationWebController::class)
            ->middleware('can:ringcode.invitations.manage')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('canjear', 'redeemCode')->name('redeem');
                Route::post('{id}/aceptar', 'accept')->whereNumber('id')->name('accept');
                Route::post('{id}/rechazar', 'reject')->whereNumber('id')->name('reject');
            });

        // ── Bitácora de Llamadas y Snapshots ─────────────────────────────────
        Route::prefix('llamadas')
            ->name('calls.')
            ->controller(CallWebController::class)
            ->middleware('can:ringcode.calls.manage')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('{uuid}/snapshot', 'snapshot')->whereUuid('uuid')->name('snapshot');
            });

        // ── Visitantes Bloqueados ────────────────────────────────────────────
        Route::prefix('bloqueados')
            ->name('blocked-callers.')
            ->controller(BlockedCallerWebController::class)
            ->middleware('can:ringcode.calls.manage')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
            });

        // ── Mis Dispositivos ─────────────────────────────────────────────────
        Route::prefix('dispositivos')
            ->name('devices.')
            ->controller(DeviceWebController::class)
            ->middleware('can:ringcode.devices.manage')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
            });
    });
