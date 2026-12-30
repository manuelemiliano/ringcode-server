<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background">
@include('layouts.backend.partials.thememode')
  <!-- Page -->
  <style>
   .page-bg {
		background-image: url('{{ asset('assets/media/images/2600x1200/bg-10.png') }}');
    }
    .dark .page-bg {
        background-image: url('{{ asset('assets/media/images/2600x1200/bg-10-dark.png') }}');
    }
  </style>
  <div class="flex items-center justify-center grow bg-center bg-no-repeat page-bg">
   <div class="kt-card max-w-[440px] w-full">
    <div action="#" class="kt-card-content p-10" id="check_email_form" method="post">
     <div class="flex flex-col items-center gap-2 lg:gap-3.5 py-4 lg:pt-5 lg:pb-10">
            @if($user->getConfig('avatar'))
                <img alt="image" class="rounded-full border-3 border-green-500 size-[140px] shrink-0" src="{{ Storage::url($user->getConfig('avatar')) }}"/>
            @else
                <div class="flex items-center justify-center h-full text-3xl font-bold text-gray-500">
                    {{ substr($user->nombres, 0, 1) }}
                </div>
            @endif
     </div>
     <h3 class="text-lg font-medium text-mono text-center mb-3">
      {{ $user->nombres }} {{ $user->apellido_paterno }}
     </h3>
     <div class="text-sm text-center text-secondary-foreground mb-7.5">
      Sesión bloqueada por inactividad
        @if (session('warning'))
            <div class="text-amber-600 text-xs mt-3 mb-2 text-left">
                {{ session('warning') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="text-red-500 text-xs mt-2 mb-3 text-left">
                {{ $errors->first('password') }}
            </div>
        @endif
      <br/>
     </div>

        <form id="lock_unlock_form" action="{{ route('system.lock.unlock') }}" method="POST">
            @csrf

            <div class="flex items-center gap-2.5">
                <label class="text-xs font-bold text-gray-600 uppercase">Contraseña</label>
                <input type="password" name="password" class="kt-input" placeholder="Ingresa tu contraseña" autofocus required>
            </div>

            <div class="border-t border-border my-7.5"></div>

            <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
                <div class="flex flex-col justify-center gap-2"></div>
                
                <div class="flex items-center gap-2.5">
                    <button type="submit" form="lock_logout_form" id="lock_logout_btn" class="kt-btn kt-btn-outline">
                    Cerrar sesión
                    </button>
                    <button type="submit" id="lock_unlock_btn" class="kt-btn kt-btn-primary">
                    Desbloquear
                    </button>
                </div>
            </div>

        </form>

        <form id="lock_logout_form" action="{{ route('logout') }}" method="POST" class="hidden">
            @csrf
        </form>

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
  <script>
    (function () {
      'use strict';

      // 1. Si el navegador restauró /bloqueo desde bfcache, recargar para validar sesión y token
      window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
          window.location.reload();
        }
      });

      // 2. Evitar doble envío en desbloqueo o cierre de sesión
      var unlockForm = document.getElementById('lock_unlock_form');
      var unlockBtn = document.getElementById('lock_unlock_btn');
      var logoutForm = document.getElementById('lock_logout_form');
      var logoutBtn = document.getElementById('lock_logout_btn');

      if (unlockForm && unlockBtn) {
        unlockForm.addEventListener('submit', function () {
          unlockBtn.disabled = true;
          if (logoutBtn) {
            logoutBtn.disabled = true;
          }
        });
      }

      if (logoutForm && logoutBtn) {
        logoutForm.addEventListener('submit', function () {
          logoutBtn.disabled = true;
          if (unlockBtn) {
            unlockBtn.disabled = true;
          }
        });
      }

      // 3. Si la pantalla de bloqueo superó SESSION_LIFETIME sin actividad, recargar al volver el foco
      // para que el servidor redirija limpiamente a /login sin mantener viva la sesión en Redis
      var pageLoadedAt = Date.now();
      var sessionLifetimeMs = {{ max(1, (int) config('session.lifetime', 120)) * 60 * 1000 }};

      function checkLocalSessionExpiry() {
        if (document.visibilityState === 'visible' && (Date.now() - pageLoadedAt) >= sessionLifetimeMs) {
          window.location.reload();
        }
      }

      document.addEventListener('visibilitychange', checkLocalSessionExpiry);
      window.addEventListener('focus', checkLocalSessionExpiry);
    })();
  </script>
 </body>
</html>
