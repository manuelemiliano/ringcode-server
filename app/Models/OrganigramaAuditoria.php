<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $organigrama_version_id
 * @property int|null $usuario_id
 * @property string $accion
 * @property string|null $entidad_tipo
 * @property int|null $entidad_id
 * @property bool $password_verificado
 * @property array<string, mixed>|null $datos_anteriores
 * @property array<string, mixed>|null $datos_nuevos
 * @property string|null $observaciones
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property \Carbon\Carbon $created_at
 */
class OrganigramaAuditoria extends Model
{
    public $timestamps = false;

    protected $table = 'organigrama_auditoria';

    protected $fillable = [
        'organigrama_version_id',
        'usuario_id',
        'accion',
        'entidad_tipo',
        'entidad_id',
        'password_verificado',
        'datos_anteriores',
        'datos_nuevos',
        'observaciones',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'organigrama_version_id' => 'integer',
        'usuario_id' => 'integer',
        'entidad_id' => 'integer',
        'password_verificado' => 'boolean',
        'datos_anteriores' => 'array',
        'datos_nuevos' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<OrganigramaVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(OrganigramaVersion::class, 'organigrama_version_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
