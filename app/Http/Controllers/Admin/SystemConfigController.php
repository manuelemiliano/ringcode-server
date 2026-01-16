<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SystemConfigController extends Controller
{
public function index()
    {
        // Agrupamos por categoría para iterar fácil en la vista
        $groupedConfigs = ConfiguracionSistema::all()->groupBy('categoria');
        $pageTitle = 'Variables del sistema';
        return view('admin.config.index', compact('groupedConfigs','pageTitle'));
    }

    public function update(Request $request)
    {
        $configs = ConfiguracionSistema::all();

        foreach ($configs as $config) {
            // El nombre del input en el HTML será la 'clave' (ej: login_max_attempts)
            // Verificamos si viene en el request
            
            if ($config->tipo_dato === 'boolean') {
                // Checkbox/Switch: Si no viene es false, si viene es true
                $newValue = $request->has($config->clave) ? 'true' : 'false';
            } else {
                // Texto/Numero: Tomamos el valor directo
                $newValue = $request->input($config->clave);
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