<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Sitio Público Extensible (Ruta raíz `public.index`)
    |--------------------------------------------------------------------------
    |
    | Permite configurar cómo responde la ruta principal del sitio público sin
    | modificar `routes/framework.php`. Cuando `mode` es 'default', cualquier
    | package de terceros que utilice `PublicSiteRegistry` (prioridad 50 por
    | defecto) o que registre su propia ruta `GET /` (`public.index`) tomará
    | el control automáticamente.
    |
    | Modos soportados:
    | - 'default'        : Vista base del framework (prioridad 0, cedible a packages).
    | - 'view'           : Renderiza una vista Blade específica.
    | - 'redirect'       : Redirige a una URL absoluta o relativa.
    | - 'redirect_route' : Redirige a una ruta nombrada de Laravel.
    | - 'controller'     : Delega a un controlador y método.
    | - 'handler'        : Delega a una clase que implemente PublicHomeHandler.
    |
    */
    'public_site' => [
        'enabled' => (bool) env('FRAMEWORK_PUBLIC_SITE_ENABLED', true),
        'uri' => (string) env('FRAMEWORK_PUBLIC_SITE_URI', '/'),
        'middleware' => ['web'],

        'mode' => (string) env('FRAMEWORK_PUBLIC_SITE_MODE', 'default'),
        'view' => (string) env('FRAMEWORK_PUBLIC_SITE_VIEW', 'pages.public.index'),
        'view_data' => [
            'pageTitle' => (string) env('FRAMEWORK_PUBLIC_SITE_TITLE', 'Site'),
        ],
        'redirect_to' => env('FRAMEWORK_PUBLIC_SITE_REDIRECT_TO'),
        'redirect_route' => env('FRAMEWORK_PUBLIC_SITE_REDIRECT_ROUTE'),
        'redirect_status' => (int) env('FRAMEWORK_PUBLIC_SITE_REDIRECT_STATUS', 302),
        'controller' => env('FRAMEWORK_PUBLIC_SITE_CONTROLLER'),
        'controller_method' => (string) env('FRAMEWORK_PUBLIC_SITE_CONTROLLER_METHOD', 'index'),
        'handler' => env('FRAMEWORK_PUBLIC_SITE_HANDLER'),
        'priority' => (int) env('FRAMEWORK_PUBLIC_SITE_PRIORITY', 100),
    ],

];
