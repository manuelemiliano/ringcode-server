<?php
// routes/web.php
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;


use App\Http\Controllers\{
    AdministracionController,
    PublicController,
    SigninController,
    AuthController,
    ForgotPasswordController,
    ResetPasswordController,
};

// Redirect public user
Route::get('/', function () { return redirect('/public'); });

// Public Site
Route::get('/', [PublicController::class, 'index'])->name('public.index');
Route::get('/signin', [SigninController::class, 'index'])->name('signin.index');

// recuperar contraseña
// Mostrar formulario
Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
    ->middleware('guest')
    ->name('password.request');
// Procesar envío
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->middleware('guest')
    ->name('password.email');
// Mostrar formulario de cambio (Viene del link del correo)
Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])
    ->middleware('guest')
    ->name('password.reset');

// Procesar el cambio
Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware('guest')
    ->name('password.update');
    

// Rutas de Autenticación
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Rutas Protegidas (Administración)
Route::middleware(['auth','no-cache'])->group(function () {
    Route::get('/administracion', [AdministracionController::class, 'index'])->name('administracion.index');
});


Route::fallback(function () {
    // Al entrar aquí, el middleware 'web' ya corrió, así que Auth funciona.
    return response()->view('errors.404', [], 404);
});