<?php

declare(strict_types=1);

namespace App\Traits;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Models\FirmaElectronicaRegistro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Trait agnóstico para dotar de firmas electrónicas polimórficas a cualquier modelo Eloquent.
 *
 * @phpstan-require-extends \Illuminate\Database\Eloquent\Model
 */
trait TieneFirmasElectronicas
{
    /**
     * @return MorphMany<FirmaElectronicaRegistro, $this>
     */
    public function firmasElectronicas(): MorphMany
    {
        return $this->morphMany(FirmaElectronicaRegistro::class, 'firmable');
    }

    public function ultimaFirmaValida(?string $contexto = null): ?FirmaElectronicaRegistro
    {
        $query = $this->firmasElectronicas()
            ->where('estado_revocacion', '!=', EstadoRevocacionCertificado::REVOCADO->value);

        if ($contexto !== null && trim($contexto) !== '') {
            $query->where('contexto', trim($contexto));
        }

        return $query
            ->orderByDesc('firmado_en')
            ->orderByDesc('id')
            ->first();
    }

    public function estaFirmadoElectronicamente(?string $contexto = null): bool
    {
        $query = $this->firmasElectronicas()
            ->where('estado_revocacion', '!=', EstadoRevocacionCertificado::REVOCADO->value);

        if ($contexto !== null && trim($contexto) !== '') {
            $query->where('contexto', trim($contexto));
        }

        return $query->exists();
    }
}
