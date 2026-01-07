<?php
// routes/web.php
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;


use App\Http\Controllers\{
    DashboardsController,
    PublicController,
    LoginController,
};

// Redirect root to dashboard
Route::get('/', function () { return redirect('/public'); });

// Public Site
Route::get('/', [PublicController::class, 'index'])->name('public.index');
Route::get('/login', [LoginController::class, 'index'])->name('login.index');

// Dashboard routes
Route::get('/dashboards', [DashboardsController::class, 'index'])->name('dashboards.index');