<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\ConfiguracionSistema;
use App\Models\LoginLog;
use App\Models\AuditLog;
use Carbon\Carbon;

class PruneSystemLogs extends Command
{
    /**
     * El nombre y firma del comando en consola.
     */
    protected $signature = 'privacy:prune-logs';

    /**
     * Descripción para php artisan list.
     */
    protected $description = 'Elimina logs de auditoría y acceso antiguos para cumplir con políticas de retención.';

    /**
     * Ejecuta la consola.
     * @return int
     */
    public function handle()
    {
        $this->info('Iniciando proceso de depuración de logs...');

        // 1. Obtener configuración
        // FIX NIVEL 9: Validar mixed antes de castear
        $valRetencion = ConfiguracionSistema::getValor('security_log_retention_days', 1825);
        $diasRetencion = is_numeric($valRetencion) ? (int) $valRetencion : 1825;

        if ($diasRetencion <= 0) {
            $this->error('Configuración de retención inválida (0 o menos). Abortando para evitar borrado total.');
            return 1;
        }

        // 2. Calcular Fecha de Corte
        $fechaCorte = Carbon::now()->subDays($diasRetencion);
        $this->comment("Eliminando registros anteriores a: " . $fechaCorte->toDateString());

        // 3. Depuración en MariaDB (Login Logs)
        $this->info("Limpiando MariaDB (login_log)...");
        
        // FIX NIVEL 9: Capturamos retorno mixed de delete()
        $rawDeletedSQL = LoginLog::where('created_at', '<', $fechaCorte)->delete();
        // Validamos que sea numérico antes de usarlo en strings
        $deletedSQL = is_numeric($rawDeletedSQL) ? (int) $rawDeletedSQL : 0;
        
        $this->info(" -> $deletedSQL registros eliminados de SQL.");

        // 4. Depuración en MongoDB (Auditoría)
        $this->info("Limpiando MongoDB (auditoria)...");
        
        // FIX NIVEL 9: Capturamos retorno mixed de delete() para Mongo
        $rawDeletedMongo = AuditLog::where('created_at', '<', $fechaCorte)->delete();
        $deletedMongo = is_numeric($rawDeletedMongo) ? (int) $rawDeletedMongo : 0;
        
        $this->info(" -> $deletedMongo documentos eliminados de NoSQL.");

        // 5. Auditoría del proceso
        // Ahora $deletedSQL y $deletedMongo son enteros garantizados, seguros para interpolar.
        \Illuminate\Support\Facades\Log::info("Privacy Prune: Se eliminaron $deletedSQL logs SQL y $deletedMongo logs Mongo anteriores a $fechaCorte.");

        $this->info('Proceso completado exitosamente.');
        return 0;
    }
}

/*
ejecutar manualmente con:
php artisan privacy:prune-logs
*/