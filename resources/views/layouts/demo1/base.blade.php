<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">
<head>
    @include('layouts.demo1.partials.head')
    @stack('demo1_css')
</head>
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
    @include('layouts.demo1.partials.sidebar')
    <!-- End of Sidebar -->
    <!-- Wrapper -->
    <div class="kt-wrapper flex grow flex-col">
        <!-- Header -->
        @include('layouts.demo1.partials.header')
        <!-- End of Header -->
        <!-- Content -->
        <main class="grow pt-5" id="content" role="content">
            @yield('content')
        </main>
        <!-- End of Content -->
        <!-- Footer -->
        @include('layouts.demo1.partials.footer')
        <!-- End of Footer -->
    </div>
    <!-- End of Wrapper -->
</div>
<!-- End of Main -->
@yield('modales')
<!-- End of Page -->
<!-- Scripts -->
@include('layouts.demo1.partials.scripts')
<script src="assets/js/layouts/demo1.js">
</script>
@stack('demo1_js')
<!-- End of Scripts -->
</body>
</html>
