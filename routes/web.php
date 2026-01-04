<?php
// routes/web.php

use App\Http\Controllers\{
    Demo1Controller, Demo2Controller, Demo3Controller, Demo4Controller, Demo5Controller,
    Demo6Controller, Demo7Controller, Demo8Controller, Demo9Controller, Demo10Controller
};
use Illuminate\Support\Facades\Route;

// Redirect root to demo1
Route::get('/', function () {
    return redirect('/demo1');
});

// Demo routes
Route::get('/demo1', [Demo1Controller::class, 'index'])->
name('demo1.index');
Route::get('/demo2', [Demo2Controller::class, 'index'])->name('demo2.index');
Route::get('/demo3', [Demo3Controller::class, 'index'])->name('demo3.index');
Route::get('/demo4', [Demo4Controller::class, 'index'])->name('demo4.index');
Route::get('/demo5', [Demo5Controller::class, 'index'])->name('demo5.index');
Route::get('/demo6', [Demo6Controller::class, 'index'])->name('demo6.index');
Route::get('/demo7', [Demo7Controller::class, 'index'])->name('demo7.index');
Route::get('/demo8', [Demo8Controller::class, 'index'])->name('demo8.index');
Route::get('/demo9', [Demo9Controller::class, 'index'])->name('demo9.index');
Route::get('/demo10', [Demo10Controller::class, 'index'])->name('demo10.index');