<?php

declare(strict_types=1);

namespace App\Enums\FirmaElectronica;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

enum EstadoVigenciaCertificado: string
{
    case VIGENTE = 'vigente';
    case PROXIMO_A_VENCER = 'proximo_a_vencer';
    case VENCIDO = 'vencido';
    case AUN_NO_VIGENTE = 'aun_no_vigente';

    /**
     * Etiqueta legible para interfaces administrativas y de usuario.
     */
    public function label(): string
    {
        return match ($this) {
            self::VIGENTE => 'Vigente',
            self::PROXIMO_A_VENCER => 'Próximo a vencer',
            self::VENCIDO => 'Vencido',
            self::AUN_NO_VIGENTE => 'Aún no vigente',
        };
    }

    /**
     * Indica si el certificado se encuentra dentro de su ventana temporal válida.
     */
    public function esVigente(): bool
    {
        return $this === self::VIGENTE || $this === self::PROXIMO_A_VENCER;
    }

    /**
     * Evalúa el estado de vigencia y los días restantes respecto a una fecha de referencia.
     *
     * @return array{estado: self, dias_restantes: int}
     */
    public static function evaluar(
        CarbonInterface $vigenteDesde,
        CarbonInterface $vigenteHasta,
        int $diasAlerta = 30,
        ?CarbonInterface $referencia = null,
    ): array {
        $ahora = $referencia !== null
            ? CarbonImmutable::instance($referencia)
            : CarbonImmutable::now();

        $desde = CarbonImmutable::instance($vigenteDesde);
        $hasta = CarbonImmutable::instance($vigenteHasta);
        $diasRestantes = (int) floor($ahora->diffInDays($hasta, false));

        if ($ahora->lt($desde)) {
            return [
                'estado' => self::AUN_NO_VIGENTE,
                'dias_restantes' => $diasRestantes,
            ];
        }

        if ($ahora->gt($hasta)) {
            return [
                'estado' => self::VENCIDO,
                'dias_restantes' => $diasRestantes,
            ];
        }

        $umbral = max(0, $diasAlerta);
        $estado = $diasRestantes <= $umbral
            ? self::PROXIMO_A_VENCER
            : self::VIGENTE;

        return [
            'estado' => $estado,
            'dias_restantes' => $diasRestantes,
        ];
    }

    /**
     * Lista de valores válidos del enum.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $estado): string => $estado->value,
            self::cases(),
        );
    }
}
