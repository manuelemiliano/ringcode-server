<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionSistema;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Branding\LogoService;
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
        // 1. Limpiar datos de configuración y políticas de auditoría en Redis (Lo más importante)
        Cache::forget('global_site_config');
        app(AuditPolicyResolver::class)->flushCache();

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
        // La categoría de Parametrización (archivos/logotipos) tiene su propio módulo.
        $groupedConfigs = ConfiguracionSistema::where('categoria', '!=', LogoService::CATEGORIA)
            ->get()
            ->groupBy('categoria');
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
        // Excluimos Parametrización: sus valores no viajan en este formulario y se vaciarían.
        $configs = ConfiguracionSistema::where('categoria', '!=', LogoService::CATEGORIA)->get();

        /** @var ConfiguracionSistema $config */
        foreach ($configs as $config) {
            // El nombre del input en el HTML será la 'clave' (ej: login_max_attempts)
            if ($config->tipo_dato === 'boolean') {
                $newValue = $request->has($config->clave) ? 'true' : 'false';
            } elseif ($config->tipo_dato === 'array') {
                // CORRECCIÓN NIVEL 9: Array Input Seguro
                // Obtenemos el input (mixed)
                $rawInput = $request->input($config->clave);
                // Validamos que sea string antes de procesar (esperamos "val1, val2")
                $rawText = is_string($rawInput) ? $rawInput : '';
                
                // 2. Explotar por comas y limpiar espacios
                if ($rawText !== '') {
                    $arrayVal = array_map('trim', explode(',', $rawText));
                    
                    // ------- GUARDIA DE INTEGRIDAD CRIPTOGRÁFICA ------
                    if ($config->clave === 'security_pii_fields') {
                        // 1. Obtener estado actual
                        /** @var array<int, string> $currentEncryptedFields */
                        $currentEncryptedFields = json_decode((string) $config->valor, true) ?? [];
                        
                        // 2. Ejecutar validación estricta
                        $error = $this->validateEncryptionIntegrity($currentEncryptedFields, $arrayVal);
                        
                        if ($error) {
                            return back()->with('error', $error)->withInput();
                        }
                    }
                    // ---------------------------------------------------
                    
                    $newValue = json_encode($arrayVal, JSON_THROW_ON_ERROR);
                    
                } else {
                    // Si intenta vaciar, también validamos
                     if ($config->clave === 'security_pii_fields') {
                        /** @var array<int, string> $currentEncryptedFields */
                        $currentEncryptedFields =  json_decode((string) $config->valor, true) ?? [];

                        $error = $this->validateEncryptionIntegrity($currentEncryptedFields, []);
                        if ($error) return back()->with('error', $error);
                     }
                    
                    $newValue = json_encode([], JSON_THROW_ON_ERROR);
                }
            } else {
                // Texto/Numero: Tomamos el valor directo
                // CORRECCIÓN NIVEL 9: Scalar Input Seguro
                $scalarInput = $request->input($config->clave);
                // is_scalar permite strings y números (útil para configs numéricas como puertos o límites)
                $newValue = is_scalar($scalarInput) ? (string) $scalarInput : '';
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