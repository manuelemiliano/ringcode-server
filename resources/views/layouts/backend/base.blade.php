<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">
<head>
    @include('layouts.backend.partials.head')
    @stack('backend_css')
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
    @include('layouts.backend.partials.sidebar')
    <!-- End of Sidebar -->
    <!-- Wrapper -->
    <div class="kt-wrapper flex grow flex-col">
        <!-- Header -->
         <?php
         if(str_starts_with($currentRoute, 'store')){
            ?>
            @include('layouts.backend.partials.headerstore')
            <?php
         }else{
            ?>
            @include('layouts.backend.partials.header')
            <?php
         }
         ?>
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
</body>
</html>
