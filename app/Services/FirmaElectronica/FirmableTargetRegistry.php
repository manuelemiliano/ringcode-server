<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica;

use App\Contracts\FirmaElectronica\FirmaActor;
use App\Contracts\FirmaElectronica\Firmable;
use App\Exceptions\FirmaElectronica\FirmaNoAutorizadaException;
use Closure;
use InvalidArgumentException;

/**
 * Registro seguro de resolvedores de entidades Firmable por contexto,
 * evitando instanciación arbitraria de clases recibidas por HTTP.
 */
class FirmableTargetRegistry
{
    /**
     * @var array<string, Closure(string, string, FirmaActor): ?Firmable>
     */
    private array $resolvers = [];

    /**
     * @param Closure(string, string, FirmaActor): ?Firmable $resolver
     */
    public function registerFirmableResolver(string $contexto, Closure $resolver): void
    {
        $normalized = trim($contexto);
        if ($normalized === '') {
            throw new InvalidArgumentException('El contexto del resolvedor firmable no puede estar vacío.');
        }

        $this->resolvers[$normalized] = $resolver;
    }

    public function hasResolver(string $contexto): bool
    {
        return isset($this->resolvers[trim($contexto)]);
    }

    /**
     * @return list<string>
     */
    public function registeredContexts(): array
    {
        return array_keys($this->resolvers);
    }

    /**
     * @throws FirmaNoAutorizadaException
     */
    public function resolve(
        string $contexto,
        string $firmableType,
        string|int $firmableId,
        FirmaActor $actor,
    ): Firmable {
        $normalized = trim($contexto);
        if (! isset($this->resolvers[$normalized])) {
            throw new FirmaNoAutorizadaException(
                "No existe un resolvedor de objetivo firmable registrado para el contexto '{$normalized}'.",
                'contexto_firmable_no_registrado',
                ['contexto' => $normalized, 'firmable_type' => $firmableType],
            );
        }

        $target = ($this->resolvers[$normalized])($firmableType, (string) $firmableId, $actor);
        if (! $target instanceof Firmable) {
            throw new FirmaNoAutorizadaException(
                "El documento o entidad solicitada no existe o no es accesible para firma en el contexto '{$normalized}'.",
                'firmable_no_encontrado',
                [
                    'contexto' => $normalized,
                    'firmable_type' => $firmableType,
                    'firmable_id' => (string) $firmableId,
                ],
            );
        }

        return $target;
    }
}
