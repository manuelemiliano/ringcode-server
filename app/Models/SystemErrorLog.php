<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
/**
 * @property mixed $_id
 * @property \Carbon\Carbon|null $datetime
 * @property string|null $message
 * @property string|null $level_name
 * @property int|null $level
 * @property array<string, mixed>|null $context
 * @property array<string, mixed>|null $extra
 */
class SystemErrorLog extends Model
{
    protected $connection = 'mongodb';


    /** @var string */ //
    protected $collection = 'system_errors'; 

    /** @var string */ //
    protected $table = 'system_errors'; 


    protected $fillable = [
        'message', 'context', 'level', 'level_name', 'channel', 'datetime', 'extra'
    ];

    protected $casts = [
        'datetime' => 'datetime',
    ];
}