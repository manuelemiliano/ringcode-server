<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaActor;
use App\Contracts\FirmaElectronica\Firmable;
use App\Exceptions\FirmaElectronica\FirmaNoAutorizadaException;
use Closure;
use InvalidArgumentException;

/**
 * Resuelve la autorización de firma electrónica combinando el permiso base ACL
 * con autorizadores específicos registrados por contexto.
 */
class FirmaAuthorizationResolver
{
    /**
     * @var array<string, list<Closure(FirmaActor, Firmable, array<string, mixed>): bool>>
     */
    private array $authorizers = [];

    /**
     * Registra un callback autorizador para un contexto (o '*' para todos).
     *
     * @param Closure(FirmaActor, Firmable, array<string, mixed>): bool $callback
     */
    public function registerAuthorizer(string $contexto, Closure $callback): void
    {
        $normalized = trim($contexto);
        if ($normalized === '') {
            throw new InvalidArgumentException('El contexto del autorizador de firma no puede estar vacío.');
        }

        $this->authorizers[$normalized][] = $callback;
    }

    public function hasAuthorizer(string $contexto): bool
    {
        return isset($this->authorizers[trim($contexto)]) && $this->authorizers[trim($contexto)] !== [];
    }

    /**
     * Verifica que el actor posea el permiso base y cumpla los autorizadores del contexto.
     *
     * @param array<string, mixed> $opciones
     *
     * @throws FirmaNoAutorizadaException
     */
    public function autorizar(
        FirmaActor $actor,
        Firmable $objetivo,
        string $contexto,
        array $opciones = [],
    ): void {
        if (! $actor->tienePermisoFirma('firma_electronica.sign')) {
            throw new FirmaNoAutorizadaException(
                'El usuario no cuenta con el permiso requerido (firma_electronica.sign) para firmar electrónicamente.',
                'permiso_firma_denegado',
                ['contexto' => $contexto, 'actor_id' => (string) $actor->firmaActorId()],
            );
        }

        $callbacks = array_merge(
            $this->authorizers['*'] ?? [],
            $this->authorizers[$contexto] ?? [],
        );

        foreach ($callbacks as $callback) {
            if (! $callback($actor, $objetivo, $opciones)) {
                throw new FirmaNoAutorizadaException(
                    "La firma electrónica fue rechazada por las reglas de autorización del contexto '{$contexto}'.",
                    'autorizador_contexto_denegado',
                    [
                        'contexto' => $contexto,
                        'firmable_type' => $objetivo->firmableTipo(),
                        'firmable_id' => (string) $objetivo->firmableId(),
                    ],
                );
            }
        }
    }
}
