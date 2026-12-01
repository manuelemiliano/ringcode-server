<?php

declare(strict_types=1);

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/**
 * Documento de bitácora forense en MongoDB (compatible con esquema v1 legado y v2 universal).
 *
 * @property string $_id
 * @property string|null $event_uuid
 * @property string|null $correlation_id
 * @property string|null $canal
 * @property array<string, mixed>|null $actor
 * @property array<string, mixed>|null $accion
 * @property array<string, mixed>|null $politica_aplicada
 * @property array<string, mixed>|null $datos
 * @property array<string, mixed>|null $integridad
 * @property bool $legal_hold
 * @property \Carbon\Carbon|null $retencion_hasta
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

    /** @var string */
    protected $collection = 'audit_logs';

    /** @var string */
    protected $table = 'audit_logs';

    /** @var list<string> */
    protected $fillable = [
        // Campos universales (BSON v2)
        'event_uuid',
        'correlation_id',
        'canal',
        'actor',
        'accion',
        'politica_aplicada',
        'datos',
        'integridad',
        'legal_hold',
        'retencion_hasta',
        // Campos legados (BSON v1) preservados por compatibilidad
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
        'retencion_hasta' => 'datetime',
        'legal_hold' => 'boolean',
        'status' => 'integer',
    ];
}
