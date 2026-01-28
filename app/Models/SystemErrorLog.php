<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class SystemErrorLog extends Model
{
    protected $connection = 'mongodb';

    // --- LA CORRECCIÓN ---
    // Forzamos el nombre exacto para que laravel no dedesca el nombre a partir del nombre del archivo
	// php artisan tinker.
	// (new \App\Models\SystemErrorLog)->getTable();
    protected $collection = 'system_errors'; 
    protected $table = 'system_errors'; 
    // ---------------------

    protected $fillable = [
        'message', 'context', 'level', 'level_name', 'channel', 'datetime', 'extra'
    ];

    protected $casts = [
        'datetime' => 'datetime',
    ];
}