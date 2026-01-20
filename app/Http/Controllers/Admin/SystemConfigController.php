<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Models\ConfiguracionUsuario;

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
            }elseif ($config->tipo_dato === 'array') {
                // 1. Obtener texto
                $rawText = $request->input($config->clave);
                // 2. Explotar por comas y limpiar espacios
                if ($rawText) {
                    $arrayVal = array_map('trim', explode(',', $rawText));
                    // ------- GUARDIA DE INTEGRIDAD CRIPTOGRÁFICA ------
                    if ($config->clave === 'security_pii_fields') {
                        // 1. Obtener estado actual (Desde BD)
                        $currentEncryptedFields = json_decode($config->valor, true) ?? [];
                        
                        // 2. Ejecutar validación estricta
                        $error = $this->validateEncryptionIntegrity($currentEncryptedFields, $arrayVal);
                        
                        if ($error) {
                            return back()->with('error', $error)->withInput();
                        }
                    }
                    // ---------------------------------------------------
                    $newValue = json_encode($arrayVal);
                } else {
                    // Si intenta vaciar, también validamos
                     if ($config->clave === 'security_pii_fields') {
                        $error = $this->validateEncryptionIntegrity(json_decode($config->valor, true) ?? [], []);
                        if ($error) return back()->with('error', $error);
                     }
                    $newValue = json_encode([]);
                }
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

        private function validateEncryptionIntegrity(array $current, array $new)
    {
        // CASO 1: INTENTO DE DESENCRIPTAR (Quitar una clave)
        // Buscamos claves que estaban antes y ya no están en la nueva lista
        $removedKeys = array_diff($current, $new);

        foreach ($removedKeys as $key) {
            // Verificamos si existe AL MENOS UN dato guardado con esta clave
            // Si existe, está encriptado en la BD. Si quitamos la regla, se leerá como basura.
            $existsData = ConfiguracionUsuario::where('clave', $key)->exists();

            if ($existsData) {
                return "Error Crítico: No puedes desactivar el cifrado para el campo '$key' porque existen registros en la base de datos. Debes desencriptarlos manualmente primero o mantener la configuración.";
            }
        }

        // CASO 2: INTENTO DE ENCRIPTAR NUEVO (Agregar una clave)
        // Buscamos claves que no estaban antes y ahora sí están
        $addedKeys = array_diff($new, $current);

        foreach ($addedKeys as $key) {
            // Verificamos si ya existen datos en texto plano
            // Si existen, al activar la regla, el sistema intentará desencriptarlos y fallará (Payload invalid).
            $existsData = ConfiguracionUsuario::where('clave', $key)->exists();

            if ($existsData) {
                return "Error de Integridad: No puedes activar el cifrado para el campo '$key' porque ya existen datos en texto plano. Debes ejecutar una migración de datos para encriptarlos primero.";
            }
        }

        return null; // Todo correcto
    }
    
}