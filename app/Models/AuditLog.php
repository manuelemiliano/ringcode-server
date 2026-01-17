<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model; // Importante: Usar el modelo de Mongo

class AuditLog extends Model
{
    // Definimos explícitamente la conexión secundaria
    protected $connection = 'mongodb';

    // En Mongo se llaman "colecciones", no tablas
    protected $collection = 'auditoria';

    protected $fillable = [
        'usuario_id',
        'usuario_nombre',
        'permiso',
        'url',
        'metodo',
        'ip',
        'user_agent',
        'status', // <--- AGREGAR ESTO
        'payload',
        'created_at',
    ];

    // Importante: Los fechas en Mongo son objetos BSON, esto ayuda a que Laravel las entienda
    protected $casts = [
        'created_at' => 'datetime',
    ];
}
