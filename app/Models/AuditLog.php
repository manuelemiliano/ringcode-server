<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/**
 * @property string $_id
 * @property int|null $usuario_id
 * @property string|null $usuario_nombre
 * @property string|null $permiso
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

    /** @var string */
    protected $collection = 'auditoria';

    /** @var list<string> */
    protected $fillable = [
        'usuario_id',
        'usuario_nombre',
        'permiso',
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