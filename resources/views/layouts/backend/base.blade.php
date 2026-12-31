<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}>

@include('layouts.backend.partials.head')
<body class="antialiased flex h-full text-base text-foreground bg-background demo1 kt-sidebar-fixed kt-header-fixed">
@include('layouts.backend.partials.thememode')
    <!-- Page -->
    <!-- Main -->
    <div class="flex grow">
        <!-- Sidebar -->
        <div class="d-flex flex-column flex-root app-root" id="kt_app_root">
            <div class="app-page flex-column flex-column-fluid" id="kt_app_page">
                
                <x-backend.sidebar />

                <div class="app-wrapper flex-column flex-row-fluid" id="kt_app_wrapper">
                    ...
                </div>
            </div>
        </div>
        <!-- End of Sidebar -->
        <!-- Wrapper -->
        <div class="kt-wrapper flex grow flex-col">
            <!-- Header -->
            @include('layouts.backend.partials.header')
            <!-- End of Header -->
            <!-- Content -->
            <main class="grow pt-5" id="content" role="content">
                @yield('content')
            </main>
            <!-- End of Content -->
            <!-- Footer -->
            @include('layouts.backend.partials.footer')
            <!-- End of Footer -->
        </div>
        <!-- End of Wrapper -->
    </div>
    <!-- End of Main -->
    <!--Aqui van 'layouts.backend.modales'-->
    <!-- End of Page -->
    <!-- Scripts -->
    @include('layouts.backend.partials.scripts')
    <script src="{{ asset('assets/js/layouts/backend.js') }}">
    </script>
    @stack('backend_js')
    <!-- End of Scripts -->
    <!-- Notificaciones Toast -->
    @include('layouts.backend.partials.toast')
    @include('layouts.backend.partials.idle-monitor')
    @stack('scripts')

    <!-- LÓGICA DE WEBSOCKETS GLOBAL -->
    @include('layouts.backend.partials.auth-listener')
</body>

</html>