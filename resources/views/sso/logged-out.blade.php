<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background dark:bg-coal-500">
@include('layouts.backend.partials.thememode')
  <!-- Page -->
  <!-- Main -->
  <div class="flex items-center justify-center grow h-full">
   <div class="flex flex-col items-center px-6">
    <div class="mb-12">
       <img alt="Sesión cerrada" class="dark:hidden max-h-[200px]" src="{{ asset('assets/media/illustrations/23.svg') }}"/>
       <img alt="Sesión cerrada" class="light:hidden max-h-[200px]" src="{{ asset('assets/media/illustrations/23-dark.svg') }}"/>
    </div>
    <span class="kt-badge kt-badge-primary kt-badge-outline mb-3">
     Acceso SSO
    </span>
    <h3 class="text-2xl font-semibold text-mono text-center mb-2">
     Sesión cerrada
    </h3>
    <div class="text-base text-center text-secondary-foreground mb-10 max-w-md">
     @if(session('status'))
      {{ session('status') }}
     @else
      Tu sesión en este aplicativo ha finalizado correctamente. Puedes iniciar sesión nuevamente cuando lo necesites.
     @endif
    </div>
    <a class="kt-btn kt-btn-primary" href="{{ route('sso.client.login') }}">Volver a iniciar sesión</a>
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
