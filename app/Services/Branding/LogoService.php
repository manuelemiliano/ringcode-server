<?php

declare(strict_types=1);

namespace App\Services\Branding;

use App\Models\ConfiguracionSistema;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Resuelve, almacena y restablece los logotipos parametrizables del sistema.
 *
 * Las especificaciones de cada logotipo viven en config/branding.php, los
 * archivos se almacenan en MinIO/S3 (disco `s3`, prefijo `branding`) para
 * soportar despliegues distribuidos en múltiples servidores, y la ruta
 * vigente se persiste en `configuracion_sistema` (categoría "Parametrización"),
 * heredando caché, observer y auditoría del modelo.
 */
class LogoService
{
    public const CATEGORIA = 'Parametrización';

    private const MIME_TYPES = [
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public function slots(): array
    {
        /** @var array<string, array<string, mixed>> $logos */
        $logos = config('branding.logos', []);

        return $logos;
    }

    public function exists(string $slot): bool
    {
        return array_key_exists($slot, $this->slots());
    }

    /**
     * @return array<string, mixed>
     */
    public function spec(string $slot): array
    {
        $slots = $this->slots();

        if (! isset($slots[$slot])) {
            throw new InvalidArgumentException("Logotipo no parametrizable: {$slot}");
        }

        return $slots[$slot];
    }

    /**
     * URL pública del logotipo vigente (en MinIO/S3 si está personalizado, o el de fábrica).
     */
    public function url(string $slot): string
    {
        $path = $this->customPath($slot);

        if ($path !== null) {
            return Storage::disk($this->disk())->url($path);
        }

        return asset($this->defaultPath($slot));
    }

    /**
     * URLs de todos los logotipos, indexadas por slot.
     *
     * @return array<string, string>
     */
    public function urls(): array
    {
        $urls = [];

        foreach (array_keys($this->slots()) as $slot) {
            $urls[$slot] = $this->url($slot);
        }

        return $urls;
    }

    public function isCustom(string $slot): bool
    {
        return $this->customPath($slot) !== null;
    }

    /**
     * Ruta relativa en el bucket MinIO/S3 (ej. `branding/logo-light-...svg`),
     * o null si se utiliza el logotipo de fábrica.
     */
    public function customPath(string $slot): ?string
    {
        try {
            $value = ConfiguracionSistema::getValor($this->configKey($slot), '');
        } catch (QueryException) {
            // El componente visual también puede construirse durante el arranque,
            // comandos o pruebas antes de que exista la tabla de configuración.
            // En ese caso se usa el logotipo de fábrica sin ocultar otros errores.
            return null;
        }

        $path = is_string($value) ? ltrim(trim($value), '/') : '';

        return $path !== '' ? $path : null;
    }

    /**
     * Guarda el nuevo logotipo en MinIO/S3, actualiza la configuración y elimina el anterior.
     */
    public function store(string $slot, UploadedFile $file): string
    {
        $this->spec($slot); // Garantiza que el slot exista

        $extension = strtolower($file->getClientOriginalExtension());
        $filename = sprintf('logo-%s-%s-%s.%s', $slot, now()->format('YmdHis'), Str::lower(Str::random(8)), $extension);
        $options = ['visibility' => 'public'];

        if (isset(self::MIME_TYPES[$extension])) {
            $options['ContentType'] = self::MIME_TYPES[$extension];
        }

        $storedPath = Storage::disk($this->disk())->putFileAs(
            $this->directory(),
            $file,
            $filename,
            $options
        );

        if ($storedPath === false) {
            throw new \RuntimeException("No fue posible almacenar el logotipo ({$slot}) en el disco {$this->disk()}.");
        }

        $previous = $this->customPath($slot);

        $this->persist($slot, $storedPath);

        if ($previous !== null && $previous !== $storedPath && Storage::disk($this->disk())->exists($previous)) {
            Storage::disk($this->disk())->delete($previous);
        }

        return $storedPath;
    }

    /**
     * Restablece el logotipo de fábrica y elimina el archivo personalizado en MinIO/S3.
     */
    public function reset(string $slot): void
    {
        $previous = $this->customPath($slot);

        $this->persist($slot, '');

        if ($previous !== null && Storage::disk($this->disk())->exists($previous)) {
            Storage::disk($this->disk())->delete($previous);
        }
    }

    public function configKey(string $slot): string
    {
        $key = $this->spec($slot)['config_key'] ?? "parametrizacion_logo_{$slot}";

        return is_string($key) ? $key : "parametrizacion_logo_{$slot}";
    }

    public function defaultPath(string $slot): string
    {
        $default = $this->spec($slot)['default'] ?? '';

        return is_string($default) ? $default : '';
    }

    private function persist(string $slot, string $value): void
    {
        $spec = $this->spec($slot);
        $label = is_string($spec['label'] ?? null) ? $spec['label'] : $slot;

        $config = ConfiguracionSistema::firstOrNew(['clave' => $this->configKey($slot)]);
        $config->fill([
            'valor' => $value,
            'categoria' => self::CATEGORIA,
            'tipo_dato' => 'file',
            'descripcion' => $label.' (ruta en MinIO/S3: '.$this->directory().').',
        ]);
        $config->save();

        // El observer limpia la caché, pero lo garantizamos aun si no hubo cambios.
        Cache::forget('sys_config_'.$this->configKey($slot));
    }

    private function disk(): string
    {
        $disk = config('branding.disk', 's3');

        return is_string($disk) && $disk !== '' ? $disk : 's3';
    }

    private function directory(): string
    {
        $dir = config('branding.directory', 'branding');

        return trim(is_string($dir) ? $dir : 'branding', '/');
    }
}
