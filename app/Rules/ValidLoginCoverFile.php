<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Valida una imagen de portada del login contra su especificación en config/branding.php:
 *  - Contenido real acorde a la extensión (WebP, JPG/JPEG o PNG).
 *  - Proporción (ancho/alto) dentro del rango permitido.
 *  - Medidas mínimas/máximas en píxeles.
 */
class ValidLoginCoverFile implements ValidationRule
{
    /**
     * @param array<string, mixed> $spec
     */
    public function __construct(private readonly array $spec) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('No se recibió un archivo válido.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $path = $value->getRealPath();

        if ($path === false) {
            $fail('No fue posible leer el archivo cargado.');

            return;
        }

        $dimensions = $this->inspectRaster($path, $extension, $fail);

        if ($dimensions === null) {
            return;
        }

        [$width, $height] = $dimensions;

        $this->assertRatio($width, $height, $fail);
        $this->assertPixelBounds($width, $height, $fail);
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function inspectRaster(string $path, string $extension, Closure $fail): ?array
    {
        $info = @getimagesize($path);
        $expected = [
            'webp' => IMAGETYPE_WEBP,
            'jpg' => IMAGETYPE_JPEG,
            'jpeg' => IMAGETYPE_JPEG,
            'png' => IMAGETYPE_PNG,
        ];

        if ($info === false || ! isset($expected[$extension]) || $info[2] !== $expected[$extension]) {
            $fail('El contenido del archivo no corresponde a una imagen '.strtoupper($extension).' válida.');

            return null;
        }

        return [(float) $info[0], (float) $info[1]];
    }

    private function assertRatio(float $width, float $height, Closure $fail): void
    {
        $min = $this->num('ratio', 'min', 0.0);
        $max = $this->num('ratio', 'max', PHP_FLOAT_MAX);
        $ratio = $width / $height;

        if ($ratio < $min || $ratio > $max) {
            $fail(sprintf(
                'La proporción de la imagen es %.2f:1 y debe estar entre %.1f:1 y %.1f:1 (ideal %.2f:1, p. ej. %d × %d px).',
                $ratio, $min, $max,
                $this->num('ratio', 'ideal', 0.0),
                (int) $this->num('recommended', 'width', 0.0),
                (int) $this->num('recommended', 'height', 0.0),
            ));
        }
    }

    private function assertPixelBounds(float $width, float $height, Closure $fail): void
    {
        $minW = $this->num('min', 'width', 0.0);
        $minH = $this->num('min', 'height', 0.0);
        $maxW = $this->num('max', 'width', PHP_FLOAT_MAX);
        $maxH = $this->num('max', 'height', PHP_FLOAT_MAX);

        if ($width < $minW || $height < $minH) {
            $fail(sprintf('La imagen mide %d × %d px; el mínimo es %d × %d px para verse nítida en la pantalla de inicio de sesión.', $width, $height, $minW, $minH));
        }

        if ($width > $maxW || $height > $maxH) {
            $fail(sprintf('La imagen mide %d × %d px; el máximo permitido es %d × %d px.', $width, $height, $maxW, $maxH));
        }
    }

    private function num(string $group, string $key, float $default): float
    {
        $section = $this->spec[$group] ?? null;
        $value = is_array($section) ? ($section[$key] ?? null) : null;

        return is_numeric($value) ? (float) $value : $default;
    }
}
