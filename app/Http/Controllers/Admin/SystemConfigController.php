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
     * @return RedirectResponse
     */
    public function clearSystemCache(): RedirectResponse
    {
        // 1. Limpiar datos de configuración en Redis (Lo más importante)
        Cache::forget('global_site_config');

        // 2. Limpiar caché de Vistas (Blade compilado)
        Artisan::call('view:clear');

        // 3. Limpiar caché de Eventos (Opcional, seguro)
        Artisan::call('event:clear');

        return back()->with('success', 'Caché del sistema y archivos temporales eliminados correctamente. Las sesiones de usuario no fueron afectadas.');
    }

    /**
     * Muestra el listado de configuraciones agrupadas.
     * @return View
     */
    public function index(): View
    {
        $groupedConfigs = ConfiguracionSistema::all()->groupBy('categoria');
        $pageTitle = 'Variables del sistema';

        return view('admin.config.index', compact('groupedConfigs', 'pageTitle'));
    }

    /**
     * Actualiza masivamente las variables del sistema.
     * @param Request $request
     * @return RedirectResponse
     */
    public function update(Request $request): RedirectResponse
    {
        $configs = ConfiguracionSistema::all();

        /** @var ConfiguracionSistema $config */
        foreach ($configs as $config) {
            // El nombre del input en el HTML será la 'clave' (ej: login_max_attempts)
            if ($config->tipo_dato === 'boolean') {
                $newValue = $request->has($config->clave) ? 'true' : 'false';
            } elseif ($config->tipo_dato === 'array') {
                // 1. Obtener texto y asegurar string
                $rawText = (string) $request->input($config->clave);
                
                // 2. Explotar por comas y limpiar espacios
                if ($rawText !== '') {
                    $arrayVal = array_map('trim', explode(',', $rawText));
                    
                    // ------- GUARDIA DE INTEGRIDAD CRIPTOGRÁFICA ------
                    if ($config->clave === 'security_pii_fields') {
                        // 1. Obtener estado actual (Cast forzado a string para Nivel 8)
                        /** @var array<int, string> $currentEncryptedFields */
                        // CORRECCIÓN: (string) para evitar pasar null
                        $currentEncryptedFields = json_decode((string) $config->valor, true) ?? [];
                        
                        // 2. Ejecutar validación estricta
                        $error = $this->validateEncryptionIntegrity($currentEncryptedFields, $arrayVal);
                        
                        if ($error) {
                            return back()->with('error', $error)->withInput();
                        }
                    }
                    // ---------------------------------------------------
                    
                    // CORRECCIÓN NIVEL 8: Usamos JSON_THROW_ON_ERROR para garantizar retorno string
                    $newValue = json_encode($arrayVal, JSON_THROW_ON_ERROR);
                    
                } else {
                    // Si intenta vaciar, también validamos
                     if ($config->clave === 'security_pii_fields') {
                        /** @var array<int, string> $currentEncryptedFields */
                        $currentEncryptedFields =  json_decode((string) $config->valor, true) ?? [];

                        $error = $this->validateEncryptionIntegrity($currentEncryptedFields, []);
                        if ($error) return back()->with('error', $error);
                     }
                    
                    // CORRECCIÓN NIVEL 8: Garantizamos string aquí también
                    $newValue = json_encode([], JSON_THROW_ON_ERROR);
                }
            } else {
                // Texto/Numero: Tomamos el valor directo
                $newValue = (string) $request->input($config->clave);
            }

            // Solo actualizamos si cambió
            if ($newValue !== $config->valor) {
                $config->valor = $newValue;
                $config->save();

                Cache::forget("sys_config_{$config->clave}");
            }
        }

        return back()->with('success', 'Parámetros del sistema actualizados correctamente.');
    }

    /**
     * Valida que no se rompa la integridad de datos cifrados.
     * @param array<int, string> $current Claves actualmente cifradas
     * @param array<int, string> $new Nuevas claves a cifrar
     * @return string|null Retorna error o null si es válido
     */
    private function validateEncryptionIntegrity(array $current, array $new): ?string
    {
        // CASO 1: INTENTO DE DESENCRIPTAR (Quitar una clave)
        $removedKeys = array_diff($current, $new);

        foreach ($removedKeys as $key) {
            $existsData = ConfiguracionUsuario::where('clave', $key)->exists();

            if ($existsData) {
                return "Error Crítico: No puedes desactivar el cifrado para el campo '$key' porque existen registros en la base de datos. Debes desencriptarlos manualmente primero o mantener la configuración.";
            }
        }

        // CASO 2: INTENTO DE ENCRIPTAR NUEVO (Agregar una clave)
        $addedKeys = array_diff($new, $current);

        foreach ($addedKeys as $key) {
            $existsData = ConfiguracionUsuario::where('clave', $key)->exists();

            if ($existsData) {
                return "Error de Integridad: No puedes activar el cifrado para el campo '$key' porque ya existen datos en texto plano. Debes ejecutar una migración de datos para encriptarlos primero.";
            }
        }

        return null; // Todo correcto
    }
}