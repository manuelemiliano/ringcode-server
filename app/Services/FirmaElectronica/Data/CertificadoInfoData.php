<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Enums\FirmaElectronica\EstadoVigenciaCertificado;
use Carbon\CarbonImmutable;

final readonly class CertificadoInfoData
{
    /**
     * @param array<string, mixed> $extensiones
     */
    public function __construct(
        public string $numeroSerie,
        public string $emisorDn,
        public string $sujetoDn,
        public ?string $nombreComun,
        public ?string $rfc,
        public ?string $curp,
        public CarbonImmutable $vigenteDesde,
        public CarbonImmutable $vigenteHasta,
        public EstadoVigenciaCertificado $estadoVigencia,
        public int $diasRestantes,
        public string $certificadoPem,
        public string $huellaSha256,
        public ?string $algoritmoLlavePublica = null,
        public array $extensiones = [],
    ) {}

    /**
     * Representación segura para respuestas JSON y vistas.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'numero_serie' => $this->numeroSerie,
            'emisor_dn' => $this->emisorDn,
            'sujeto_dn' => $this->sujetoDn,
            'nombre_comun' => $this->nombreComun,
            'rfc' => $this->rfc,
            'curp' => $this->curp,
            'vigente_desde' => $this->vigenteDesde->toIso8601String(),
            'vigente_hasta' => $this->vigenteHasta->toIso8601String(),
            'estado_vigencia' => $this->estadoVigencia->value,
            'estado_vigencia_label' => $this->estadoVigencia->label(),
            'dias_restantes' => $this->diasRestantes,
            'huella_sha256' => $this->huellaSha256,
            'algoritmo_llave_publica' => $this->algoritmoLlavePublica,
        ];
    }
}
