<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">

<head>
    <base href="../../../../">
    <title>
        {{ $documento->nombre }} - Requerido
    </title>
    <meta charset="utf-8" />
    <meta content="follow, index" name="robots" />
    <link href="https://127.0.0.1:8001/metronic-tailwind-html/demo1/authentication/classic/check-email"
        rel="canonical" />
    <meta content="width=device-width, initial-scale=1, shrink-to-fit=no" name="viewport" />
    <meta content="Check email page, styled with Tailwind CSS" name="description" />
    <meta content="@keenthemes" name="twitter:site" />
    <meta content="@keenthemes" name="twitter:creator" />
    <meta content="summary_large_image" name="twitter:card" />
    <meta content="Metronic - Tailwind CSS Check Email" name="twitter:title" />
    <meta content="Check email page, styled with Tailwind CSS" name="twitter:description" />
    <meta content="assets/media/app/og-image.png" name="twitter:image" />
    <meta content="https://127.0.0.1:8001/metronic-tailwind-html/demo1/authentication/classic/check-email"
        property="og:url" />
    <meta content="en_US" property="og:locale" />
    <meta content="website" property="og:type" />
    <meta content="@keenthemes" property="og:site_name" />
    <meta content="Metronic - Tailwind CSS Check Email" property="og:title" />
    <meta content="Check email page, styled with Tailwind CSS" property="og:description" />
    <meta content="assets/media/app/og-image.png" property="og:image" />
    <link href="assets/media/app/apple-touch-icon.png" rel="apple-touch-icon" sizes="180x180" />
    <link href="assets/media/app/favicon-32x32.png" rel="icon" sizes="32x32" type="image/png" />
    <link href="assets/media/app/favicon-16x16.png" rel="icon" sizes="16x16" type="image/png" />
    <link href="assets/media/app/favicon.ico" rel="shortcut icon" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link href="assets/vendors/apexcharts/apexcharts.css" rel="stylesheet" />
    <link href="assets/vendors/keenicons/styles.bundle.css" rel="stylesheet" />
    <link href="assets/css/styles.css" rel="stylesheet" />
</head>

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


    <div class="kt-container-fixed" style="margin-top:50px;">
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
    <script src="assets/js/core.bundle.js">
    </script>
    <script src="assets/vendors/ktui/ktui.min.js">
    </script>
    <script src="assets/vendors/apexcharts/apexcharts.min.js">
    </script>
    <!-- End of Scripts -->
</body>

</html>