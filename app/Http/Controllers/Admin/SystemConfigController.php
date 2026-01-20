<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SystemConfigController extends Controller
{
    /**
     * Limpieza Quirúrgica de Caché (No mata sesiones)
     */
    public function clearSystemCache()
    {
        // 1. Limpiar datos de configuración en Redis (Lo más importante)
        Cache::forget('global_site_config');

        // 2. Limpiar caché de Vistas (Blade compilado)
        // Esto hace que los cambios en HTML/CSS se reflejen
        Artisan::call('view:clear');

        // 3. Limpiar caché de Eventos (Opcional, seguro)
        Artisan::call('event:clear');

        // IMPORTANTE: NO ejecutamos 'config:clear' ni 'optimize:clear' aquí.
        // Hacerlo rompe el guardado de la sesión del usuario actual.
        
        // NO EJECUTAMOS 'cache:clear' PORQUE ESO BORRARÍA SESIONES EN REDIS
        return back()->with('success', 'Caché del sistema y archivos temporales eliminados correctamente. Las sesiones de usuario no fueron afectadas.');
    }

    /**
     * Muestra el listado de configuraciones agrupadas.
     * * @return View
     */
    public function index(): View
    {
        // Agrupamos por categoría para iterar fácil en la vista
        $groupedConfigs = ConfiguracionSistema::all()->groupBy('categoria');
        $pageTitle = 'Variables del sistema';

        return view('admin.config.index', compact('groupedConfigs', 'pageTitle'));
    }

    /**
     * Actualiza masivamente las variables del sistema.
     * * @param Request $request
     * @return RedirectResponse
     */
    public function update(Request $request): RedirectResponse
    {
        $configs = ConfiguracionSistema::all();

        /** @var ConfiguracionSistema $config */
        foreach ($configs as $config) {
            // El nombre del input en el HTML será la 'clave' (ej: login_max_attempts)
            if ($config->tipo_dato === 'boolean') {
                // Checkbox/Switch: Si no viene es false, si viene es true
                $newValue = $request->has($config->clave) ? 'true' : 'false';
            } else {
                // Texto/Numero: Tomamos el valor directo
                $newValue = (string) $request->input($config->clave);
            }

            // Solo actualizamos si cambió
            if ($newValue !== $config->valor) {
                $config->valor = $newValue;
                $config->save();

                // IMPORTANTE: Limpiar caché de esta clave específica
                Cache::forget("sys_config_{$config->clave}");
            }
        }

        return back()->with('success', 'Parámetros del sistema actualizados correctamente.');
    }
}