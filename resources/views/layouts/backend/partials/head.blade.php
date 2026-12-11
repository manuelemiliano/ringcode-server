<head>
    <meta charset="utf-8"/>
    <meta name="csrf-token" content="{{ csrf_token() }}"/>
    
    {{-- TÍTULO DINÁMICO --}}
    <title>
        {{ $pageTitle ?? 'Dashboard' }} | {{ $config['system_app_name'] ?? config('app.name') }}
    </title>

    {{-- METADATOS Y SEO --}}
    <meta content="follow, index" name="robots"/>
    <link href="{{ url()->current() }}" rel="canonical"/>
    <meta content="width=device-width, initial-scale=1, shrink-to-fit=no" name="viewport"/>
    <meta content="{{ $pageDescription ?? ($config['system_default_description'] ?? '') }}" name="description"/>

    {{-- TWITTER CARDS --}}
    <meta content="{{ $config['social_twitter_handle'] ?? '@manuelaguado' }}" name="twitter:site"/>
    <meta content="{{ $config['social_twitter_handle'] ?? '@manuelaguado' }}" name="twitter:creator"/>
    <meta content="summary_large_image" name="twitter:card"/>
    <meta content="{{ $pageTitle ?? '' }}" name="twitter:title"/>
    <meta content="{{ $pageDescription ?? '' }}" name="twitter:description"/>
    <meta content="{{ asset('assets/media/app/og-image.png') }}" name="twitter:image"/>

    {{-- OPEN GRAPH --}}
    <meta content="{{ url()->current() }}" property="og:url"/>
    <meta content="{{ str_replace('_', '-', app()->getLocale()) }}" property="og:locale"/>
    <meta content="website" property="og:type"/>
    <meta content="{{ $config['system_app_name'] ?? config('app.name') }}" property="og:site_name"/>
    <meta content="{{ $pageTitle ?? '' }}" property="og:title"/>
    <meta content="{{ $pageDescription ?? '' }}" property="og:description"/>
    <meta content="{{ asset('assets/media/app/og-image.png') }}" property="og:image"/>

    {{-- ICONOS --}}
    <link href="{{ asset('assets/media/app/apple-touch-icon.png') }}" rel="apple-touch-icon" sizes="180x180"/>
    <link href="{{ asset('assets/media/app/favicon-32x32.png') }}" rel="icon" sizes="32x32" type="image/png"/>
    <link href="{{ asset('assets/media/app/favicon-16x16.png') }}" rel="icon" sizes="16x16" type="image/png"/>
    <link href="{{ asset('assets/media/app/favicon.ico') }}" rel="shortcut icon"/>

    {{-- FUENTES --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Vibes&display=swap" rel="stylesheet">

    {{-- VITE (Reverb/Sockets) - CARGAR ANTES DE ESTILOS DEL TEMA --}}
    {{-- Esto evita que el reset de Tailwind rompa los estilos de Metronic --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- ESTILOS (Orden idéntico al original que funciona) --}}
    @stack('vendor_css')
    
    <link href="{{ asset('assets/vendors/apexcharts/apexcharts.css') }}" rel="stylesheet"/>
    <link href="{{ asset('assets/vendors/keenicons/styles.bundle.css') }}" rel="stylesheet"/>
    
    {{-- Estilo Principal de Metronic (Debe ir al final para ganar prioridad) --}}
    <link href="{{ asset('assets/css/styles.css') }}" rel="stylesheet"/>

    {{-- Estilos de Tablas Adaptativas (móvil con botón +) --}}
    @include('layouts.backend.partials.adaptive-table-styles')

    {{-- STACKS PERSONALIZADOS --}}
    @stack('backend_css')
    @stack('custom_css')
    @stack('styles')
</head>