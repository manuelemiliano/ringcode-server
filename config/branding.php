<?php

/*
|--------------------------------------------------------------------------
| Parametrización de identidad gráfica (Logotipos)
|--------------------------------------------------------------------------
|
| Fuente única de verdad para las especificaciones técnicas de cada
| logotipo parametrizable. El formulario, la validación y el sidebar
| leen estos valores, de modo que cambiar una medida aquí impacta en
| toda la cadena sin tocar código.
|
| Referencia de diseño: el sidebar renderiza el logotipo con una altura
| mínima de 34px (clase min-h-[34px]). El arte original mide 101 × 22
| unidades (proporción ≈ 4.5:1).
|
*/

return [

    // Disco S3/MinIO (config/filesystems.php) y prefijo dentro del bucket donde se guardan los archivos.
    'disk' => env('BRANDING_DISK', 's3'),
    'directory' => 'branding',

    // Peso máximo permitido en KB.
    'max_kb' => 512,

    // Formatos admitidos, en orden de preferencia (SVG es el recomendado).
    'formats' => ['svg', 'png', 'webp'],
    'preferred_format' => 'svg',

    'logos' => [

        'light' => [
            'label' => 'Logotipo para tema claro',
            'description' => 'Se muestra en el encabezado del menú lateral cuando el sistema está en modo claro. Use colores oscuros sobre fondo transparente.',
            'config_key' => 'parametrizacion_logo_light',
            'default' => 'assets/media/app/default-logo.svg',
            'preview_bg' => 'light',
            'recommended' => ['width' => 450, 'height' => 100], // px (raster) o viewBox (SVG)
            'min' => ['width' => 300, 'height' => 68],          // 2x la altura de render (34px)
            'max' => ['width' => 2000, 'height' => 450],
            'ratio' => ['min' => 3.5, 'max' => 5.5, 'ideal' => 4.5],
        ],

        'dark' => [
            'label' => 'Logotipo para tema oscuro',
            'description' => 'Se muestra en el encabezado del menú lateral cuando el sistema está en modo oscuro. Use colores claros sobre fondo transparente.',
            'config_key' => 'parametrizacion_logo_dark',
            'default' => 'assets/media/app/default-logo-dark.svg',
            'preview_bg' => 'dark',
            'recommended' => ['width' => 450, 'height' => 100],
            'min' => ['width' => 300, 'height' => 68],
            'max' => ['width' => 2000, 'height' => 450],
            'ratio' => ['min' => 3.5, 'max' => 5.5, 'ideal' => 4.5],
        ],

    ],
];
