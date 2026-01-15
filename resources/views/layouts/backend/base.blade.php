<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}>

@include('layouts.backend.partials.head')

<body class="antialiased flex h-full text-base text-foreground bg-background demo1 kt-sidebar-fixed kt-header-fixed">
    <!-- Theme Mode -->
    <script>
        const defaultThemeMode = 'light'; // light|dark|system
        let themeMode;

        if (document.documentElement) {
            if (localStorage.getItem('kt-theme')) {
                themeMode = localStorage.getItem('kt-theme');
            } else if (
                document.documentElement.hasAttribute('data-kt-theme-mode')
            ) {
                themeMode =
                    document.documentElement.getAttribute('data-kt-theme-mode');
            } else {
                themeMode = defaultThemeMode;
            }

            if (themeMode === 'system') {
                themeMode = window.matchMedia('(prefers-color-scheme: dark)').matches
                    ? 'dark'
                    : 'light';
            }

            document.documentElement.classList.add(themeMode);
        }
    </script>
    <!-- End of Theme Mode -->
    <!-- Page -->
    <!-- Main -->
    <div class="flex grow">
        <!-- Sidebar -->
        @include('layouts.backend.partials.sidebar')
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
    @include('layouts.backend.modales')
    <!-- End of Page -->
    <!-- Scripts -->
    @include('layouts.backend.partials.scripts')
    <script src="assets/js/layouts/backend.js">
    </script>
    @stack('backend_js')
    <!-- End of Scripts -->
    <!-- Notificaciones Toast -->
    @include('layouts.backend.partials.toast')
    @include('layouts.backend.partials.idle-monitor')
    @stack('scripts')

    <!-- LÓGICA DE WEBSOCKETS GLOBAL -->
    @auth
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                setTimeout(() => {
                    if (window.Echo) {
                        // Nos suscribimos a NUESTRO canal privado
                        const userId = "{{ auth()->id() }}";

                        window.Echo.private('user.' + userId)
                            .listen('.session.terminated', (e) => {
                                console.warn('¡Orden de desconexión recibida!');

                                // Mostrar alerta visual antes de morir (opcional)
                                // Swal.fire(...) o KTToast

                                // Forzar recarga. 
                                // Como la sesión ya se borró en el servidor, 
                                // la recarga activará el Middleware CheckActiveSession y lo mandará al Login.
                                window.location.reload();
                            });

                        console.log('Escuchando canal privado: user.' + userId);
                    }
                }, 500);
            });
        </script>
    @endauth
</body>

</html>