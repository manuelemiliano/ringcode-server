<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Log;
use App\Jobs\RingCode\CleanupCallSnapshotsJob;
use App\Models\ConfiguracionSistema;

// Definición de comandos de consola (No afecta al scheduler directamente, pero está bien mantenerlo aquí)
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * --------------------------------------------------------------------------
 * TAREAS PROGRAMADAS (SCHEDULER)
 * --------------------------------------------------------------------------
 * Nota de Arquitectura: Todas las tareas recurrentes deben llevar ->onOneServer()
 * para evitar ejecución duplicada en el entorno de Cluster/Load Balancer.
 */

// 1. Limpieza de Logs (Comando directo)
Schedule::command('privacy:prune-logs')
    ->dailyAt('03:00')
    ->onOneServer(); // Bloqueo atómico activo

// 1b. Re-inyección automática de respaldo cifrado en disco cuando MongoDB se recupera
Schedule::command('audit:replay-fallback')
    ->everyFiveMinutes()
    ->onOneServer();

// 2. Sistema de Backup (Lógica dinámica)
Schedule::call(function () {
    // 1. Leemos configuración
    // Nota: Como estamos dentro de dailyAt('02:00'), este código solo se ejecuta a esa hora.
    $frecuenciaDias = (int) ConfiguracionSistema::getValor('backup_frequency_days', 1);
    
    // Aquí podrías agregar lógica adicional. 
    // Por ejemplo: verificar en BD cuándo fue el último backup exitoso 
    // para respetar "$frecuenciaDias" si es mayor a 1.
    
    Log::info('Iniciando proceso de Backup distribuido (Atomic Lock adquirido).');

    // 2. Ejecutamos el comando real
    // Usamos call() directo para capturar excepciones si fuera necesario
    Artisan::call('system:backup');
    
    Log::info('Proceso de Backup finalizado correctamente.');

})
->dailyAt('02:00') // Define el disparador temporal
->name('system-backup-dynamic') // IMPORTANTE: Nombre único para el mutex en Redis cuando usamos Closures
->onOneServer(); // EL REQUERIMIENTO: Garantiza ejecución única en el cluster


// 3. Limpieza programada de fotografías temporales de visitantes (cola 'low')
Schedule::job(new CleanupCallSnapshotsJob(), 'low')
    ->hourly()
    ->name('ringcode-cleanup-call-snapshots')
    ->onOneServer();

/*
 * TAREA DE DIAGNÓSTICO (ELIMINAR TRAS VERIFICACIÓN)
 * Verifica que el Cron corre con el usuario correcto y que el bloqueo atómico funciona.
 
Schedule::call(function () {
    $user = exec('whoami');
    $server = gethostname();
    \Illuminate\Support\Facades\Log::info("CRON AUDIT: Ejecutado en [$server] por [$user]");
})
->everyMinute()
->name('cron-audit-task') // <--- LÍNEA OBLIGATORIA AGREGADA
->onOneServer();

*/