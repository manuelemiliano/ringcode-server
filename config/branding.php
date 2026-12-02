<?php

/*
|--------------------------------------------------------------------------
| Parametrización de identidad gráfica (Logotipos y portada de login)
|--------------------------------------------------------------------------
|
| Fuente única de verdad para las especificaciones técnicas de cada
| recurso gráfico parametrizable. Los formularios, las validaciones, el
| sidebar y la portada de login leen estos valores, de modo que cambiar
| una medida aquí impacta en toda la cadena sin tocar código.
|
| Referencia de diseño (logotipos): el sidebar renderiza el logotipo con
| una altura mínima de 34px (clase min-h-[34px]). El arte original mide
| 101 × 22 unidades (proporción ≈ 4.5:1).
|
| Referencia de diseño (portada de login): el panel derecho de las
| pantallas de autenticación (.branded-bg) ocupa la mitad del viewport
| con `background-size: cover`.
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

    // Imagen de portada de la pantalla de inicio de sesión (.branded-bg).
    // Comparte el mismo disco (s3/MinIO) y directorio (`branding`) que los logotipos.
    'login_cover' => [

        // Peso máximo permitido en KB (2 MB).
        'max_kb' => 2048,

        // Formatos admitidos, en orden de preferencia (WebP es el recomendado).
        'formats' => ['webp', 'jpg', 'jpeg', 'png'],
        'preferred_format' => 'webp',

        'slots' => [

            'light' => [
                'label' => 'Imagen de login para tema claro',
                'description' => 'Se muestra como portada en las pantallas de inicio de sesión y recuperación de acceso cuando el sistema está en modo claro.',
                'config_key' => 'parametrizacion_login_cover_light',
                'default' => 'assets/media/images/2600x1600/1.png',
                'preview_bg' => 'light',
                'recommended' => ['width' => 1600, 'height' => 1200],
                'min' => ['width' => 800, 'height' => 600],
                'max' => ['width' => 4000, 'height' => 4000],
                'ratio' => ['min' => 0.5, 'max' => 2.5, 'ideal' => 1.33],
            ],

            'dark' => [
                'label' => 'Imagen de login para tema oscuro',
                'description' => 'Se muestra como portada en las pantallas de inicio de sesión y recuperación de acceso cuando el sistema está en modo oscuro.',
                'config_key' => 'parametrizacion_login_cover_dark',
                'default' => 'assets/media/images/2600x1600/1-dark.webp',
                'preview_bg' => 'dark',
                'recommended' => ['width' => 1600, 'height' => 1200],
                'min' => ['width' => 800, 'height' => 600],
                'max' => ['width' => 4000, 'height' => 4000],
                'ratio' => ['min' => 0.5, 'max' => 2.5, 'ideal' => 1.33],
            ],

        ],

    ],
];
