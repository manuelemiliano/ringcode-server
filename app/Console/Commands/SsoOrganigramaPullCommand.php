<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Organigrama\OrganigramaReplicaSyncService;
use Illuminate\Console\Command;

final class SsoOrganigramaPullCommand extends Command
{
    protected $signature = 'sso:organigrama-pull {--force : Fuerza la re-aplicación del snapshot aunque el hash coincida}';

    protected $description = 'Descarga y reconcilia el snapshot completo del Organigrama desde el SSO Central.';

    public function handle(OrganigramaReplicaSyncService $syncService): int
    {
        if (config('sso.mode') !== 'remote' || config('sso.organigrama_sync') !== true) {
            $this->error('La sincronización de organigrama SSO requiere AUTH_MODE=remote y SSO_ORGANIGRAMA_SYNC=true.');

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $this->info($force
            ? 'Iniciando sincronización forzada de organigrama desde SSO...'
            : 'Iniciando sincronización de organigrama desde SSO...');

        try {
            $resultado = $syncService->pullSnapshot($force);
        } catch (\Throwable $e) {
            $this->error('Error al sincronizar el organigrama desde SSO: ' . $e->getMessage());

            return self::FAILURE;
        }

        $status = is_string($resultado['status'] ?? null) ? $resultado['status'] : 'unknown';
        $hash = is_string($resultado['hash'] ?? null) ? $resultado['hash'] : 'N/A';
        $versiones = is_numeric($resultado['versiones_sincronizadas'] ?? null)
            ? (int) $resultado['versiones_sincronizadas']
            : 0;

        match ($status) {
            'disabled' => $this->warn('El SSO Central reportó sync_enabled = false. No se realizaron cambios.'),
            'up_to_date' => $this->info("El organigrama local ya está actualizado (hash: {$hash})."),
            'synced' => $this->info("Sincronización completada. Versiones sincronizadas: {$versiones}. Hash actual: {$hash}."),
            default => $this->line("Estado reportado: {$status}."),
        };

        return self::SUCCESS;
    }
}
