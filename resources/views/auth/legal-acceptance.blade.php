<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">

@include('layouts.backend.partials.head')

<body class="antialiased flex h-full text-base text-foreground bg-background">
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
    <style>
        .page-bg {
            background-image: url('assets/media/images/2600x1200/bg-10.png');
        }

        .dark .page-bg {
            background-image: url('assets/media/images/2600x1200/bg-10-dark.png');
        }

        /* Estilos Markdown */
        .prose h1 {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 1rem;
        }

        .prose h2 {
            font-size: 1.25rem;
            font-weight: bold;
            margin-top: 1.5rem;
            margin-bottom: 0.5rem;
        }

        .prose p {
            margin-bottom: 1rem;
            line-height: 1.6;
        }

        .prose ul {
            list-style: disc;
            padding-left: 1.5rem;
            margin-bottom: 1rem;
        }
    </style>


    <div class="kt-container-fixed" style="display: flex;justify-content: center;margin-top:50px;padding-bottom:50px;">
        <div class="grid gap-5 lg:gap-7.5">
            <div class="kt-card">
                <div class="kt-card-content flex flex-col items-center gap-2.5 py-7.5">
                    <div class="flex flex-col gap-5 lg:gap-7.5">
                        <div class="flex flex-col gap-3">
                            <!-- Header -->
                            <div class="bg-white border-b px-8 py-6 sticky top-0 z-10">
                                <div class="flex items-center gap-3">
                                    <span
                                        class="bg-blue-100 text-blue-800 text-xs font-semibold px-2.5 py-0.5 rounded">Importante</span>
                                    <span class="text-gray-500 text-sm">v{{ $version->version }}</span>
                                </div>
                                <h1 class="text-2xl font-bold text-gray-900 mt-2">{{ $documento->nombre }}</h1>
                                <p class="text-gray-500 text-sm">Por favor lea detenidamente el siguiente documento para
                                    continuar.</p>
                            </div>

                            <!-- Contenido Scrollable -->
                            <div class="flex-1 overflow-y-auto p-8 bg-gray-50">
                                <div class="prose max-w-none text-gray-700">
                                    {!! $htmlContent !!}
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-5 justify-between">
                            <div class="flex flex-col gap-1">&nbsp;</div>
                            <div class="flex gap-2.5">
                                <form action="{{ route('logout') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="kt-btn kt-btn-outline">
                                        <i class="ki-filled ki-cross"></i>
                                        No acepto (logout)
                                    </button>
                                </form>
                                <form action="{{ route('legal.accept', $documento->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="kt-btn kt-btn-primary" href="#">
                                        <i class="ki-filled ki-check"></i>
                                        He leído y acepto los términos
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>



    <!-- End of Page -->
  <!-- Scripts -->
  <!-- Core JS -->
  <script src="{{ asset('assets/js/core.bundle.js') }}"></script>

  <!-- Vendors JS -->
  <script src="{{ asset('assets/vendors/ktui/ktui.min.js') }}"></script>
  <script src="{{ asset('assets/vendors/apexcharts/apexcharts.min.js') }}"></script>
  <!-- End of Scripts -->
</body>

</html>