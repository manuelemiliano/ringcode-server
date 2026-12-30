<?php

declare(strict_types=1);

namespace App\Contracts\FirmaElectronica;

/**
 * Contrato ligero para desacoplar al actor firmante del modelo concreto de usuario.
 */
interface FirmaActor
{
    public function firmaActorId(): int|string;

    public function firmaActorTipo(): string;

    public function firmaActorNombre(): string;

    public function firmaActorCorreo(): ?string;

    public function firmaActorRfc(): ?string;

    public function firmaActorCurp(): ?string;

    public function tienePermisoFirma(string $permiso): bool;
}
