<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background dark:bg-coal-500">
@include('layouts.backend.partials.thememode')
  <!-- Page -->
  <!-- Main -->
  <div class="flex items-center justify-center grow h-full">
   <div class="flex flex-col items-center">
    <div class="mb-16">
       <img alt="image" class="dark:hidden max-h-[200px]" src="{{ asset('assets/media/illustrations/23.svg') }}"/>
       <img alt="image" class="light:hidden max-h-[200px]" src="{{ asset('assets/media/illustrations/23-dark.svg') }}"/>
    </div>
    <span class="kt-badge kt-badge-primary kt-badge-outline mb-3">
     Error 419
    </span>
    <h3 class="text-2xl font-semibold text-mono text-center mb-2">
     La página caducó
    </h3>
    <div class="text-base text-center text-secondary-foreground mb-8">
     La solicitud no pudo procesarse porque el token de seguridad (CSRF) caducó.
    </div>
    <div class="flex items-center gap-3">
     <a href="{{ route('login') }}" class="kt-btn kt-btn-primary">
      Volver al inicio de sesión
     </a>
     <button type="button" onclick="window.location.reload()" class="kt-btn kt-btn-outline">
      Recargar página
     </button>
    </div>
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
