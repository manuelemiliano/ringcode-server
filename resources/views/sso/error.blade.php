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
     Error de acceso SSO
    </span>
    @if(session('errors'))
    <h3 class="text-2xl font-semibold text-mono text-center mb-2">
     {{ session('errors')->first('sso') }}
    </h3>
    @endif
    <div class="text-base text-center text-secondary-foreground mb-10">
     La solicitud a la página no puede ser procesada <br>porque existen errores de validación en el servidor SSO.
    </div>
    @php
        $rawBaseUrl = config('sso.base_url');
        $ssoBaseUrl = is_string($rawBaseUrl) ? rtrim(trim($rawBaseUrl), '/') : '';
        $rawEndSessionPath = config('sso.end_session_path', '/sso/signout');
        $endSessionPath = is_string($rawEndSessionPath) && trim($rawEndSessionPath) !== ''
            ? '/' . ltrim(trim($rawEndSessionPath), '/')
            : '/sso/signout';
        $globalLogoutUrl = null;
        if ($ssoBaseUrl !== '') {
            if (str_ends_with($endSessionPath, '/end-session')) {
                $globalLogoutUrl = $ssoBaseUrl . $endSessionPath . '?post_logout_redirect_uri=' . urlencode(route('sso.client.logged_out'));
            } else {
                $globalLogoutUrl = $ssoBaseUrl . $endSessionPath . '?redirect=' . urlencode(url('/'));
            }
        }
    @endphp
    <div class="flex flex-wrap items-center justify-center gap-3">
     <a class="kt-btn kt-btn-primary" href="{{ route('sso.client.login') }}">Intentar de nuevo</a>
     @if($globalLogoutUrl !== null)
      <a class="kt-btn kt-btn-outline" href="{{ $globalLogoutUrl }}">Cambiar de cuenta / Cerrar sesión global</a>
     @endif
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