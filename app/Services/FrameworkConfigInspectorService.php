<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

class FrameworkConfigInspectorService
{
    public const CACHE_KEY = 'admin_dashboard_framework_config_audit';

    private const CACHE_TTL_SECONDS = 60;

    /**
     * Ejecuta el script Python de inspección de configuraciones del framework (Nginx, Supervisor,
     * MinIO, servicios base y coherencia de dominio/.env) con caché de corta duración.
     *
     * @param bool $forceRefresh
     * @return array<string, mixed>
     */
    public function inspect(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::CACHE_KEY);
        }

        /** @var array<string, mixed> $result */
        $result = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            return $this->runPythonInspector();
        });

        return $result;
    }

    /**
     * Limpia el caché del último resultado de auditoría de configuración.
     */
    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Invoca el script Python de forma segura (sin shell interpolation) y decodifica su JSON.
     *
     * @param list<string> $extraArgs Argumentos adicionales (p. ej. rutas personalizadas en pruebas)
     * @return array<string, mixed>
     */
    public function runPythonInspector(array $extraArgs = []): array
    {
        $scriptPath = base_path('python/scripts/inspect_framework_configs.py');

        if (! is_file($scriptPath)) {
            return $this->fallbackError('No se encontró el script python/scripts/inspect_framework_configs.py.');
        }

        $phpVersion = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;

        $command = array_merge(
            [
                'python3',
                $scriptPath,
                '--project-path',
                base_path(),
                '--php-version',
                $phpVersion,
            ],
            $extraArgs
        );

        try {
            $process = Process::timeout(10)->run($command);

            if (! $process->successful()) {
                $err = trim($process->errorOutput());

                return $this->fallbackError($err !== '' ? $err : 'El auditor Python finalizó con error.');
            }

            $decoded = json_decode($process->output(), true);

            if (! is_array($decoded) || ! isset($decoded['sections']) || ! is_array($decoded['sections'])) {
                return $this->fallbackError('Respuesta JSON inválida del auditor de configuraciones.');
            }

            /** @var array<string, mixed> $result */
            $result = [];
            foreach ($decoded as $key => $value) {
                if (is_string($key)) {
                    $result[$key] = $value;
                }
            }

            return $result;
        } catch (\Throwable $e) {
            return $this->fallbackError($e->getMessage());
        }
    }

    /**
     * Estructura segura de respaldo cuando el inspector no puede ejecutarse.
     *
     * @return array<string, mixed>
     */
    private function fallbackError(string $message): array
    {
        return [
            'available' => false,
            'error' => $message,
            'context' => [
                'project_path' => base_path(),
                'public_path' => public_path(),
                'app_url' => is_string(config('app.url')) ? config('app.url') : '-',
                'app_host' => '-',
                'php_version' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
                'checked_at' => now()->format('d/m/Y H:i:s'),
            ],
            'summary' => [
                'total' => 0,
                'ok' => 0,
                'warning' => 0,
                'error' => 0,
                'status' => 'warning',
            ],
            'sections' => [],
        ];
    }
}
