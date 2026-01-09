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
        'metodo',      // GET, POST, PUT
        'ip',
        'user_agent',  // Navegador
        'payload',     // Datos enviados (Request)
        'created_at'
    ];
}