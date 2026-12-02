<?php

declare(strict_types=1);

namespace App\Services\Branding;

use App\Models\ConfiguracionSistema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Resuelve, almacena y restablece las imágenes de portada de la pantalla de login.
 *
 * Las especificaciones viven en config/branding.php (`login_cover`), los
 * archivos se almacenan en MinIO/S3 en el mismo disco y prefijo que los
 * logotipos (`s3` / `branding`), y la ruta vigente se persiste en
 * `configuracion_sistema` (categoría "Parametrización"), heredando caché,
 * observer y auditoría del modelo.
 */
class LoginCoverService
{
    public const CATEGORIA = LogoService::CATEGORIA;

    private const MIME_TYPES = [
        'webp' => 'image/webp',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public function slots(): array
    {
        /** @var array<string, array<string, mixed>> $slots */
        $slots = config('branding.login_cover.slots', []);

        return $slots;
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
            throw new InvalidArgumentException("Imagen de login no parametrizable: {$slot}");
        }

        return $slots[$slot];
    }

    /**
     * URL pública de la imagen vigente (en MinIO/S3 si está personalizada, o la de fábrica).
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
     * URLs de todas las imágenes de portada, indexadas por slot.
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
     * Ruta relativa en el bucket MinIO/S3 (ej. `branding/login-cover-light-...webp`),
     * o null si se utiliza la imagen de fábrica.
     */
    public function customPath(string $slot): ?string
    {
        $value = ConfiguracionSistema::getValor($this->configKey($slot), '');
        $path = is_string($value) ? ltrim(trim($value), '/') : '';

        return $path !== '' ? $path : null;
    }

    /**
     * Guarda la nueva imagen en MinIO/S3 (misma ruta que los logotipos), actualiza la configuración y elimina la anterior.
     */
    public function store(string $slot, UploadedFile $file): string
    {
        $this->spec($slot); // Garantiza que el slot exista

        $extension = strtolower($file->getClientOriginalExtension());
        $filename = sprintf('login-cover-%s-%s-%s.%s', $slot, now()->format('YmdHis'), Str::lower(Str::random(8)), $extension);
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
            throw new \RuntimeException("No fue posible almacenar la imagen de login ({$slot}) en el disco {$this->disk()}.");
        }

        $previous = $this->customPath($slot);

        $this->persist($slot, $storedPath);

        if ($previous !== null && $previous !== $storedPath && Storage::disk($this->disk())->exists($previous)) {
            Storage::disk($this->disk())->delete($previous);
        }

        return $storedPath;
    }

    /**
     * Restablece la imagen de fábrica y elimina el archivo personalizado en MinIO/S3.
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
        $key = $this->spec($slot)['config_key'] ?? "parametrizacion_login_cover_{$slot}";

        return is_string($key) ? $key : "parametrizacion_login_cover_{$slot}";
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
