<?php
// routes/web.php

use App\Http\Controllers\{
    Demo1Controller
};
use Illuminate\Support\Facades\Route;

// Redirect root to demo1
Route::get('/', function () {
    return redirect('/demo1');
});

// Demo routes
Route::get('/demo1', [Demo1Controller::class, 'index'])->name('demo1.index');