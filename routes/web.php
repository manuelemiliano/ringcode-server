<?php
// routes/web.php

use App\Http\Controllers\{
    BackendController
};
use Illuminate\Support\Facades\Route;

// Redirect root to demo1
Route::get('/', function () {
    return redirect('/backend');
});

// Demo routes
Route::get('/backend', [BackendController::class, 'index'])->name('backend.index');
Route::get('/dashboards/darksidebar', [BackendController::class, 'darksidebar'])->name('backend.darksidebar');
