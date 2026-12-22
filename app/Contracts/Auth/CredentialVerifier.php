<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

use App\Models\Usuario;

interface CredentialVerifier
{
    /**
     * @return array{verified: bool, error: string|null, delegated: bool}
     */
    public function verify(Usuario $actor, string $password, string $action): array;
}
