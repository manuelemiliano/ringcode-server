<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SsoDetachCommand extends Command
{
    protected $signature = 'sso:detach {--force : Ejecuta la desvinculación sin solicitar confirmación interactiva}';

    protected $description = 'Desvincula el aplicativo del SSO Central y prepara la operación en modo Stand-Alone conservando todos los datos e IDs locales.';

    public function handle(): int
    {
        $force = (bool) $this->option('force');

        if (! $force) {
            $confirmado = $this->confirm(
                '¿Confirmas desvincular este aplicativo del SSO? Los usuarios gestionados por SSO deberán restablecer su contraseña local y todas las entidades replicadas pasarán a gestión local.'
            );

            if (! $confirmado) {
                $this->info('Operación cancelada.');

                return self::SUCCESS;
            }
        }

        /** @var array<string, int> $conteos */
        $conteos = DB::transaction(static function (): array {
            $resultados = [];

            if (Schema::hasTable('usuarios') && Schema::hasColumn('usuarios', 'sso_managed')) {
                $update = ['sso_managed' => false];
                if (Schema::hasColumn('usuarios', 'must_change_password')) {
                    $update['must_change_password'] = true;
                }

                $resultados['usuarios'] = DB::table('usuarios')
                    ->where('sso_managed', true)
                    ->update($update);
            }

            $tablas = [
                'role_user',
                'dependencias',
                'puestos_cargos',
                'areas',
                'organigrama_versiones',
                'organigrama_asignaciones',
            ];

            foreach ($tablas as $tabla) {
                if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'sso_managed')) {
                    $resultados[$tabla] = DB::table($tabla)
                        ->where('sso_managed', true)
                        ->update(['sso_managed' => false]);
                }
            }

            return $resultados;
        });

        $this->info('Desvinculación SSO completada exitosamente:');
        foreach ($conteos as $tabla => $cantidad) {
            $this->line("  - {$tabla}: {$cantidad} registro(s) actualizado(s)");
        }

        $this->newLine();
        $this->warn('Paso manual requerido en .env:');
        $this->line('  1. Cambia AUTH_MODE=local');
        $this->line('  2. Cambia SSO_ORGANIGRAMA_SYNC=false');
        $this->line('  3. Ejecuta: php artisan config:clear');

        return self::SUCCESS;
    }
}
