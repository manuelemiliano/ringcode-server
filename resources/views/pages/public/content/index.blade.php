<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}>
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background dark:bg-coal-500">
@include('layouts.backend.partials.thememode')
  <!-- Page -->
  <!-- Main -->
  <div class="flex items-center justify-center grow h-full">
   <div class="flex flex-col items-center">
    <div class="mb-16">
     <img alt="image" class="dark:hidden" style="width: 300px;" src="{{ asset('assets/media/illustrations/manuti.png') }}"/>
     <img alt="image" class="light:hidden" style="width: 300px;" src="{{ asset('assets/media/illustrations/manuti.png') }}"/>
    </div>
    <h3 class="vibes-regular text-2xl font-semibold text-mono text-center mb-2" style="font-size:3em;">
     {{ $config['system_app_name'] ?? config('app.name') }}
    </h3>
    <br/><br/>
    <a class="kt-btn kt-btn-primary flex justify-center" href="{{ route(name: 'login') }}">
     Login
    </a>
   </div>
  </div>
  <!-- End of Main -->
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
