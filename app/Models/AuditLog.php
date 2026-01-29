<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/**
 * @property string $_id
 * @property int|null $usuario_id
 * @property string|null $usuario_nombre
 * @property string|null $permiso
 * @property string|null $name
 * @property string $url
 * @property string $metodo
 * @property string $ip
 * @property string $user_agent
 * @property int $status
 * @property array<string, mixed>|string|null $payload
 * @property \Carbon\Carbon $created_at
 */
class AuditLog extends Model
{
    /** @var string */
    protected $connection = 'mongodb';

    // el nombre lo obtiene del nombre del archivo

    /* Tu Clase: AuditLog
    La Lógica de Laravel:
    Separa las mayúsculas: Audit, Log.
    Convierte a minúsculas y guiones bajos (snake_case):audit_log.
    Pluraliza la última palabra: audit_logs.
     */
    /** @var string */
    protected $collection = 'audit_logs';
    protected $table = 'audit_logs'; 

    /** @var list<string> */
    protected $fillable = [
        'usuario_id',
        'usuario_nombre',
        'permiso',
        'name',
        'url',
        'metodo',
        'ip',
        'user_agent',
        'status',
        'payload',
        'created_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'created_at' => 'datetime',
        'status' => 'integer',
    ];
}