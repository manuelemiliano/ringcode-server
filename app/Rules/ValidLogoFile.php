<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use DOMDocument;
use DOMElement;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Valida un logotipo contra su especificación de config/branding.php:
 *  - Contenido real acorde a la extensión (SVG, PNG o WebP).
 *  - Proporción (ancho/alto) dentro del rango permitido.
 *  - Medidas mínimas/máximas en píxeles para formatos raster.
 *  - SVG seguro: sin scripts, manejadores de eventos, DOCTYPE/entidades
 *    ni referencias externas (previene XSS/XXE al servir el archivo).
 */
class ValidLogoFile implements ValidationRule
{
    private const FORBIDDEN_SVG_ELEMENTS = [
        'script', 'foreignobject', 'iframe', 'embed', 'object', 'handler', 'listener',
    ];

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

        $dimensions = $extension === 'svg'
            ? $this->inspectSvg($path, $fail)
            : $this->inspectRaster($path, $extension, $fail);

        if ($dimensions === null) {
            return;
        }

        [$width, $height] = $dimensions;

        $this->assertRatio($width, $height, $fail);

        if ($extension !== 'svg') {
            $this->assertPixelBounds($width, $height, $fail);
        }
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function inspectSvg(string $path, Closure $fail): ?array
    {
        $content = (string) file_get_contents($path);

        if (trim($content) === '') {
            $fail('El archivo SVG está vacío.');

            return null;
        }

        // XXE / Billion laughs: no se aceptan DOCTYPE ni entidades.
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $content) === 1) {
            $fail('El SVG no debe contener declaraciones DOCTYPE ni ENTITY.');

            return null;
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($content, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->documentElement;

        if (! $loaded || ! $root instanceof DOMElement || strtolower($root->localName ?? '') !== 'svg') {
            $fail('El archivo no es un SVG válido.');

            return null;
        }

        if (! $this->isSafeSvg($dom)) {
            $fail('El SVG contiene elementos no permitidos (scripts, eventos, contenido embebido o referencias externas). Exporte el archivo como "SVG plano/optimizado".');

            return null;
        }

        $dimensions = $this->svgDimensions($root);

        if ($dimensions === null) {
            $fail('El SVG debe declarar un atributo viewBox (o width y height) para determinar sus proporciones.');
        }

        return $dimensions;
    }

    private function isSafeSvg(DOMDocument $dom): bool
    {
        foreach ($dom->getElementsByTagName('*') as $element) {
            if (in_array(strtolower($element->localName ?? ''), self::FORBIDDEN_SVG_ELEMENTS, true)) {
                return false;
            }

            foreach ($element->attributes ?? [] as $attr) {
                $name = strtolower($attr->localName ?? $attr->nodeName);
                $val = strtolower(preg_replace('/\s+/', '', (string) $attr->nodeValue) ?? '');

                if (str_starts_with($name, 'on')) {
                    return false;
                }

                if (str_contains($val, 'javascript:') || str_contains($val, 'vbscript:')) {
                    return false;
                }

                // Sólo se permiten referencias internas (#id) o imágenes embebidas en data URI.
                if ($name === 'href' && $val !== '' && ! str_starts_with($val, '#') && ! preg_match('#^data:image/(png|jpe?g|gif|webp);#', $val)) {
                    return false;
                }

                if ($name === 'style' && (str_contains($val, '@import') || preg_match('/url\((?!["\']?#)/', $val) === 1)) {
                    return false;
                }
            }
        }

        foreach ($dom->getElementsByTagName('style') as $style) {
            $css = strtolower((string) $style->textContent);
            if (str_contains($css, '@import') || str_contains($css, 'javascript:') || preg_match('/url\((?!["\']?#)/', $css) === 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function svgDimensions(DOMElement $root): ?array
    {
        $viewBox = trim($root->getAttribute('viewBox'));

        if ($viewBox !== '') {
            $parts = preg_split('/[\s,]+/', $viewBox) ?: [];
            if (count($parts) === 4 && is_numeric($parts[2]) && is_numeric($parts[3]) && (float) $parts[2] > 0 && (float) $parts[3] > 0) {
                return [(float) $parts[2], (float) $parts[3]];
            }
        }

        $width = (float) $root->getAttribute('width');
        $height = (float) $root->getAttribute('height');

        if ($width > 0 && $height > 0 && ! str_contains($root->getAttribute('width'), '%')) {
            return [$width, $height];
        }

        return null;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function inspectRaster(string $path, string $extension, Closure $fail): ?array
    {
        $info = @getimagesize($path);
        $expected = ['png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP];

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
                'La proporción del logotipo es %.2f:1 y debe estar entre %.1f:1 y %.1f:1 (ideal %.1f:1, p. ej. %d × %d px).',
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
            $fail(sprintf('La imagen mide %d × %d px; el mínimo es %d × %d px para verse nítida en pantallas de alta densidad.', $width, $height, $minW, $minH));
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
