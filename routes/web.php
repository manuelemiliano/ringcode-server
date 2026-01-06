<?php
// routes/web.php

use App\Http\Controllers\{
    DashboardsController,
};
use Illuminate\Support\Facades\Route;

// Redirect root to dashboard
Route::get('/', function () { return redirect('/dashboards'); });

// Dashboard routes
Route::get('/dashboards', [DashboardsController::class, 'index'])->name('dashboards.index');