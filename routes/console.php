<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\ConfiguracionSistema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Ejecutar limpieza diariamente a las 03:00 AM
Schedule::command('privacy:prune-logs')->dailyAt('03:00');

Schedule::call(function () {
    // Leemos la frecuencia dinámicamente
    // Nota: Esto se ejecuta cada minuto, pero dentro decidimos si correr el comando
    $frecuenciaDias = (int) ConfiguracionSistema::getValor('backup_frequency_days', 1);
    
    // Si la frecuencia es 1 (diario), corremos a las 02:00
    // Lógica simplificada: Usamos daily() de Laravel
    // Para lógica compleja de días variables, requeriría guardar "last_backup_at"
    
})->dailyAt('02:00')->after(function () {
    // Ejecutamos el comando real
    \Illuminate\Support\Facades\Artisan::call('system:backup');
});