<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\OrganigramaInmutableException;
use App\Services\Organigrama\OrganigramaSyncContext;
use App\Traits\AppliesOrganigramaScope;
use App\Traits\TracksAuditChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string|null $uuid
 * @property bool $sso_managed
 * @property int $organigrama_version_id
 * @property int $area_id
 * @property int $usuario_id
 * @property int $puesto_cargo_id
 * @property bool $es_titular
 * @property \Carbon\Carbon|null $fecha_inicio
 * @property \Carbon\Carbon|null $fecha_fin
 * @property bool $activo
 * @property string|null $documento_numero
 * @property \Carbon\Carbon|null $documento_fecha
 * @property string|null $documento_archivo_path
 * @property string|null $documento_archivo_nombre
 * @property string|null $documento_archivo_sha256
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $deleted_at
 * @property-read OrganigramaVersion|null $version
 * @property-read Area|null $area
 * @property-read Usuario|null $usuario
 * @property-read PuestoCargo|null $puestoCargo
 */
class OrganigramaAsignacion extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<self>> */
    use AppliesOrganigramaScope, HasFactory, SoftDeletes, TracksAuditChanges;

    protected $table = 'organigrama_asignaciones';

    protected $fillable = [
        'uuid',
        'sso_managed',
        'organigrama_version_id',
        'area_id',
        'usuario_id',
        'puesto_cargo_id',
        'es_titular',
        'fecha_inicio',
        'fecha_fin',
        'activo',
        'documento_numero',
        'documento_fecha',
        'documento_archivo_path',
        'documento_archivo_nombre',
        'documento_archivo_sha256',
    ];

    protected $casts = [
        'sso_managed' => 'boolean',
        'organigrama_version_id' => 'integer',
        'area_id' => 'integer',
        'usuario_id' => 'integer',
        'puesto_cargo_id' => 'integer',
        'es_titular' => 'boolean',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'activo' => 'boolean',
        'documento_fecha' => 'date',
    ];

    protected static function booted(): void
    {
        $guard = static function (self $asignacion): void {
            $version = OrganigramaVersion::find($asignacion->organigrama_version_id);
            if ($version === null || $version->esBorrador()) {
                return;
            }

            if ($version->esHistorica()) {
                throw new OrganigramaInmutableException(
                    "No se pueden modificar las asignaciones de la versión histórica {$version->numero_version} porque es inmutable."
                );
            }

            // En versión definitiva, se permiten cambios si el contexto SSO está activo o si el modo flexible está habilitado
            if (! OrganigramaSyncContext::isActive()
                && ! app(\App\Services\Organigrama\OrganigramaService::class)->asignacionesEnVivoHabilitadas()
            ) {
                throw new OrganigramaInmutableException(
                    "No se pueden modificar las asignaciones de la versión definitiva {$version->numero_version} en modo estricto. Trabaja sobre un borrador y emite una nueva versión."
                );
            }
        };

        static::creating(static function (self $asignacion) use ($guard): void {
            if (empty($asignacion->uuid)) {
                $asignacion->uuid = Str::uuid()->toString();
            }

            $guard($asignacion);
        });
        static::updating($guard);
        static::deleting($guard);
    }

    /**
     * @return BelongsTo<OrganigramaVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(OrganigramaVersion::class, 'organigrama_version_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<PuestoCargo, $this>
     */
    public function puestoCargo(): BelongsTo
    {
        return $this->belongsTo(PuestoCargo::class, 'puesto_cargo_id');
    }
}
