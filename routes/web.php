<?php
// routes/web.php
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;


use App\Http\Controllers\{
    AdministracionController,
    PublicController,
    AuthController,
    ForgotPasswordController,
    ResetPasswordController,
};
use App\Http\Controllers\Admin\{
    ActiveSessionController,
};

// Redirect public user
Route::get('/', function () { return redirect('/public'); });

// Public Site
Route::get('/', [PublicController::class, 'index'])->name('public.index');

// recuperar contraseña
// Mostrar formulario
Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
    ->middleware('guest')
    ->name('password.request');
// Procesar envío
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->middleware(['guest', 'auditar:solicitud_reset_password'])
    ->name('password.email');
// Mostrar formulario de cambio (Viene del link del correo)
Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])
    ->middleware('guest')
    ->name('password.reset');

// Procesar el cambio
Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware(['guest', 'auditar:cambio_password_exitoso'])
    ->name('password.update');
    

// Rutas de Autenticación
Route::get('/login', [AuthController::class, 'showLogin'])
        ->middleware('guest')
        ->name('login');
Route::post('/login', [AuthController::class, 'login'])
        ->middleware(['guest','auditar:intento_login']) // <--- AGREGAR ESTO
        ->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware(['auth', 'auditar:cierre_sesion']) // <--- AGREGAR ESTO
        ->name('logout');


// Rutas Protegidas (Administración)
Route::middleware(['auth','no-cache','auditar','check.session'])->group(function () {
    Route::get('/administracion', [AdministracionController::class, 'index'])->name('administracion.index');
    // Gestión de Sesiones
    Route::get('/sesiones-activas', [ActiveSessionController::class, 'index'])
        ->middleware('can:sessions.manage')
        ->name('admin.sessions.index');

    Route::delete('/sesiones-activas/{id}', [ActiveSessionController::class, 'destroy'])
        ->middleware('can:sessions.manage') // Mismo permiso
        ->name('admin.sessions.destroy');
});


Route::fallback(function () {
    // Al entrar aquí, el middleware 'web' ya corrió, así que Auth funciona.
    return response()->view('errors.404', [], 404);
});