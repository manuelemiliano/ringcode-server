<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Enums\FirmaElectronica\EstadoVigenciaCertificado;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use App\Traits\TracksAuditChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Certificado público (.cer) almacenado en la bóveda personal del usuario en MinIO.
 *
 * @property int $id
 * @property string $uuid
 * @property int $usuario_id
 * @property string|null $alias
 * @property string $storage_disk
 * @property string $storage_path
 * @property string $archivo_sha256
 * @property int $archivo_tamano_bytes
 * @property string $certificado_serie
 * @property string $certificado_huella_sha256
 * @property string $certificado_emisor
 * @property string|null $certificado_sujeto_nombre
 * @property string|null $certificado_sujeto_rfc
 * @property string|null $certificado_sujeto_curp
 * @property string|null $algoritmo_llave_publica
 * @property CarbonImmutable $vigente_desde
 * @property CarbonImmutable $vigente_hasta
 * @property EstadoRevocacionCertificado $estado_revocacion
 * @property CarbonImmutable|null $ultima_verificacion_en
 * @property string|null $detalle_ultima_verificacion
 * @property bool $es_predeterminado
 * @property bool $activo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Usuario $usuario
 */
class FirmaElectronicaCertificadoUsuario extends Model
{
    use SoftDeletes;
    use TracksAuditChanges;

    protected $table = 'firma_electronica_certificados_usuario';

    protected $fillable = [
        'uuid',
        'usuario_id',
        'alias',
        'storage_disk',
        'storage_path',
        'archivo_sha256',
        'archivo_tamano_bytes',
        'certificado_serie',
        'certificado_huella_sha256',
        'certificado_emisor',
        'certificado_sujeto_nombre',
        'certificado_sujeto_rfc',
        'certificado_sujeto_curp',
        'algoritmo_llave_publica',
        'vigente_desde',
        'vigente_hasta',
        'estado_revocacion',
        'ultima_verificacion_en',
        'detalle_ultima_verificacion',
        'es_predeterminado',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'archivo_tamano_bytes' => 'integer',
            'vigente_desde' => 'immutable_datetime',
            'vigente_hasta' => 'immutable_datetime',
            'estado_revocacion' => EstadoRevocacionCertificado::class,
            'ultima_verificacion_en' => 'immutable_datetime',
            'es_predeterminado' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $certificado): void {
            $uuid = $certificado->getAttribute('uuid');
            if (! is_string($uuid) || trim($uuid) === '') {
                $certificado->uuid = Str::uuid()->toString();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeDelUsuario(Builder $query, int $usuarioId): Builder
    {
        return $query->where('usuario_id', $usuarioId);
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function estadoVigencia(?int $diasAlerta = null): EstadoVigenciaCertificado
    {
        $umbral = $diasAlerta ?? app(FirmaElectronicaConfigResolver::class)->certificadoAlertaVencimientoDias();

        return EstadoVigenciaCertificado::evaluar($this->vigente_desde, $this->vigente_hasta, $umbral)['estado'];
    }

    public function diasRestantesVigencia(): int
    {
        return EstadoVigenciaCertificado::evaluar($this->vigente_desde, $this->vigente_hasta, 0)['dias_restantes'];
    }
}
