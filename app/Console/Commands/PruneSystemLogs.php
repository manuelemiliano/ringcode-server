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
        // Default: 5 años (1825 días) si no está configurado, por seguridad.
        $diasRetencion = (int) ConfiguracionSistema::getValor('security_log_retention_days', 1825);

        if ($diasRetencion <= 0) {
            $this->error('Configuración de retención inválida (0 o menos). Abortando para evitar borrado total.');
            return 1;
        }

        // 2. Calcular Fecha de Corte
        $fechaCorte = Carbon::now()->subDays($diasRetencion);
        $this->comment("Eliminando registros anteriores a: " . $fechaCorte->toDateString());

        // 3. Depuración en MariaDB (Login Logs)
        $this->info("Limpiando MariaDB (login_log)...");
        // Usamos chunking o delete directo dependiendo del volumen. 
        // Para millones de registros, un delete directo puede bloquear la tabla, 
        // pero Laravel maneja bien deletes por rango de fechas indexadas.
        $deletedSQL = LoginLog::where('created_at', '<', $fechaCorte)->delete();
        $this->info(" -> $deletedSQL registros eliminados de SQL.");

        // 4. Depuración en MongoDB (Auditoría)
        $this->info("Limpiando MongoDB (auditoria)...");
        // Mongo es muy rápido para esto.
        $deletedMongo = AuditLog::where('created_at', '<', $fechaCorte)->delete();
        $this->info(" -> $deletedMongo documentos eliminados de NoSQL.");

        // 5. Auditoría del proceso (Opcional: Guardamos que se hizo la limpieza)
        // Guardamos un log simple en el log de sistema de Laravel (archivo)
        \Illuminate\Support\Facades\Log::info("Privacy Prune: Se eliminaron $deletedSQL logs SQL y $deletedMongo logs Mongo anteriores a $fechaCorte.");

        $this->info('Proceso completado exitosamente.');
        return 0;
    }
}

/*
ejecutar manualmente con:
php artisan privacy:prune-logs
*/