<?php
// routes/web.php

use App\Http\Controllers\{
    DashboardsController,
    ProfileController
};
use Illuminate\Support\Facades\Route;

// Redirect root to dashboard
Route::get('/', function () { return redirect('/dashboards'); });

// Dashboard routes
Route::get('/dashboards', [DashboardsController::class, 'index'])->name('dashboards.index');
Route::get('/dashboards/darksidebar', [DashboardsController::class, 'darksidebar'])->name('dashboards.darksidebar');

// Profiles routes
Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
