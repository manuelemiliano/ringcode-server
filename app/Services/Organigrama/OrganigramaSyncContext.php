<?php

declare(strict_types=1);

namespace App\Services\Organigrama;

final class OrganigramaSyncContext
{
    private static int $depth = 0;

    /**
     * Ejecuta un callback dentro de un contexto autorizado de sincronización SSO.
     * Soporta llamadas reentrantes mediante contador de profundidad.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth = max(0, self::$depth - 1);
        }
    }

    /**
     * Doble candado de seguridad: solo activo dentro de run() y cuando el aplicativo
     * opera en modo remote con sincronización de organigrama habilitada.
     */
    public static function isActive(): bool
    {
        return self::$depth > 0
            && config('sso.mode') === 'remote'
            && config('sso.organigrama_sync') === true;
    }
}
