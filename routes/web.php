<?php
// routes/web.php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;


use App\Http\Controllers\{
    DashboardsController,
};

// Redirect root to dashboard
Route::get('/', function () { return redirect('/dashboards'); });

// Dashboard routes
Route::get('/dashboards', [DashboardsController::class, 'index'])->name('dashboards.index');