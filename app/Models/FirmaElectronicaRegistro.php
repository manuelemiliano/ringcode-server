<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Traits\TracksAuditChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Evidencia criptográfica inmutable de una firma electrónica emitida.
 *
 * @property int $id
 * @property string $uuid
 * @property string $contexto
 * @property string $firmable_type
 * @property string $firmable_id
 * @property string|null $actor_type
 * @property string $actor_id
 * @property ModoFirmaElectronica $modo_firma
 * @property string $driver
 * @property AlgoritmoFirma $algoritmo
 * @property string $hash_documento
 * @property string $cadena_original
 * @property string $firma_digital
 * @property string $certificado_serie
 * @property string $certificado_emisor
 * @property string|null $certificado_sujeto_nombre
 * @property string|null $certificado_sujeto_rfc
 * @property string|null $certificado_sujeto_curp
 * @property CarbonImmutable $certificado_vigente_desde
 * @property CarbonImmutable $certificado_vigente_hasta
 * @property string $certificado_pem
 * @property EstadoRevocacionCertificado $estado_revocacion
 * @property string|null $sello_tiempo_token
 * @property string|null $sello_tiempo_storage_path
 * @property CarbonImmutable|null $sello_tiempo_en
 * @property string|null $ip
 * @property string|null $user_agent
 * @property array<string, mixed>|null $metadatos_json
 * @property CarbonImmutable $firmado_en
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Model|null $firmable
 * @property-read Model|null $actor
 */
class FirmaElectronicaRegistro extends Model
{
    use TracksAuditChanges;

    protected $table = 'firmas_electronicas';

    protected $fillable = [
        'uuid',
        'contexto',
        'firmable_type',
        'firmable_id',
        'actor_type',
        'actor_id',
        'modo_firma',
        'driver',
        'algoritmo',
        'hash_documento',
        'cadena_original',
        'firma_digital',
        'certificado_serie',
        'certificado_emisor',
        'certificado_sujeto_nombre',
        'certificado_sujeto_rfc',
        'certificado_sujeto_curp',
        'certificado_vigente_desde',
        'certificado_vigente_hasta',
        'certificado_pem',
        'estado_revocacion',
        'sello_tiempo_token',
        'sello_tiempo_storage_path',
        'sello_tiempo_en',
        'ip',
        'user_agent',
        'metadatos_json',
        'firmado_en',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'modo_firma' => ModoFirmaElectronica::class,
            'algoritmo' => AlgoritmoFirma::class,
            'estado_revocacion' => EstadoRevocacionCertificado::class,
            'certificado_vigente_desde' => 'immutable_datetime',
            'certificado_vigente_hasta' => 'immutable_datetime',
            'sello_tiempo_en' => 'immutable_datetime',
            'firmado_en' => 'immutable_datetime',
            'metadatos_json' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $registro): void {
            $uuid = $registro->getAttribute('uuid');
            if (! is_string($uuid) || trim($uuid) === '') {
                $registro->uuid = Str::uuid()->toString();
            }
        });
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function firmable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Excluye blobs pesados redundantes de los snapshots de auditoría.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return [
            'certificado_pem',
            'sello_tiempo_token',
        ];
    }
}
