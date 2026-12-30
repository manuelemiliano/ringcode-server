<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background">
@include('layouts.backend.partials.thememode')
  <!-- Page -->
@include('layouts.backend.partials.logincover')
  <div class="grid lg:grid-cols-2 grow">
   <div class="flex justify-center items-center p-8 lg:p-10 order-2 lg:order-1">
    <div class="kt-card max-w-[370px] w-full">
      <!-- Mensaje de cambio de contraseña exitoso -->
      @if (session('status'))
      <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4 text-sm">
        {{ session('status') }}
      </div>
      <!-- Fin mensaje de cambio de contraseña exitoso -->

      @endif
     <form action="{{ route('login.post') }}" method="POST" class="kt-card-content flex flex-col gap-5 p-10" id="sign_in_form">
      @csrf <!-- Token de seguridad obligatorio -->
      <div class="text-center mb-2.5">
       <h3 class="text-lg font-medium text-mono leading-none mb-2.5">
        Ingresar
       </h3>
      </div>

    <!-- Campo usuario correo -->
      <div class="flex flex-col gap-1">
       <label class="kt-form-label font-normal text-mono">
        Correo
       </label>
       <input type="text" id="login" name="login" 
            class="kt-input" 
            placeholder="admin@email.com" 
            value="{{ old('login') }}"/>
        @error('login')
            <span class="text-xs text-red-500 mt-1">{{ $message }}</span>
        @enderror
      </div>


      <!-- Campo contraseña -->
      <div class="flex flex-col gap-1">
       <div class="flex items-center justify-between gap-1">
        <label class="kt-form-label font-normal text-mono">
         Contraseña
        </label>
        <a tabindex="-1" class="text-sm kt-link shrink-0" href="{{ route('password.request') }}">
         ¿Olvidaste la contraseña?
        </a>
       </div>
       <div class="kt-input" data-kt-toggle-password="true">
        <input  type="password" 
                id="password" name="password" 
                placeholder="Enter Password" value=""/>
        <button class="kt-btn kt-btn-sm kt-btn-ghost kt-btn-icon bg-transparent! -me-1.5" data-kt-toggle-password-trigger="true" type="button">
         <span class="kt-toggle-password-active:hidden">
          <i class="ki-filled ki-eye text-muted-foreground">
          </i>
         </span>
         <span class="hidden kt-toggle-password-active:block">
          <i class="ki-filled ki-eye-slash text-muted-foreground">
          </i>
         </span>
        </button>
       </div>
      </div>

      <!-- Campo recordarme -->
      <label class="kt-label">
       <input id="remember" name="remember" class="kt-checkbox kt-checkbox-sm" type="checkbox" value="1"/>
       <span class="kt-checkbox-label">
        Recordar sesión
       </span>
      </label>
      <button type="submit" id="sign_in_submit" class="kt-btn kt-btn-primary flex justify-center grow">
       Ingresar
      </button>
     </form>
    </div>
   </div>
   <div class="lg:rounded-xl lg:border lg:border-border lg:m-5 order-1 lg:order-2 bg-top xxl:bg-center xl:bg-cover bg-no-repeat branded-bg"></div>
  </div>
  <!-- End of Page -->
  <!-- Scripts -->
  <!-- Core JS -->
  <script src="{{ asset('assets/js/core.bundle.js') }}"></script>

  <!-- Vendors JS -->
  <script src="{{ asset('assets/vendors/ktui/ktui.min.js') }}"></script>
  <script src="{{ asset('assets/vendors/apexcharts/apexcharts.min.js') }}"></script>
  <script src="{{ asset('assets/js/sweetalert2@11.js') }}"></script>
  <!-- End of Scripts -->
   @include('layouts.backend.partials.toast')
  <script>
    (function () {
      'use strict';

      // 1. Si el navegador restauró /login desde bfcache, recargar para obtener un token CSRF vigente
      window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
          window.location.reload();
        }
      });

      var form = document.getElementById('sign_in_form');
      var submitBtn = document.getElementById('sign_in_submit');

      // 2. Evitar doble envío que invalida el token en el segundo POST
      if (form && submitBtn) {
        form.addEventListener('submit', function () {
          submitBtn.disabled = true;
        });
      }

      // 3. Renovación silenciosa de token CSRF en /login
      var refreshUrl = "{{ route('csrf.refresh') }}";
      var sessionLifetimeMin = {{ max(5, (int) config('session.lifetime', 120)) }};
      var refreshIntervalMs = Math.max(5, Math.min(30, sessionLifetimeMin - 5)) * 60 * 1000;
      var minFocusRefreshGapMs = 60 * 1000;
      var lastRefreshAt = Date.now();
      var isRefreshing = false;

      function refreshCsrfToken() {
        if (isRefreshing) {
          return;
        }
        isRefreshing = true;

        fetch(refreshUrl, {
          method: 'GET',
          credentials: 'same-origin',
          cache: 'no-store',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          }
        })
          .then(function (response) {
            if (!response.ok) {
              return null;
            }
            return response.json();
          })
          .then(function (data) {
            if (!data || typeof data.token !== 'string' || data.token.length === 0) {
              return;
            }
            lastRefreshAt = Date.now();

            if (form) {
              var tokenInput = form.querySelector('input[name="_token"]');
              if (tokenInput) {
                tokenInput.value = data.token;
              }
            }

            var metaToken = document.querySelector('meta[name="csrf-token"]');
            if (metaToken) {
              metaToken.setAttribute('content', data.token);
            }
          })
          .catch(function () {
            // Silencioso: si no hay red, el interceptor 419 manejará el envío
          })
          .finally(function () {
            isRefreshing = false;
          });
      }

      setInterval(function () {
        if (document.visibilityState === 'visible') {
          refreshCsrfToken();
        }
      }, refreshIntervalMs);

      function handleReturnToTab() {
        if (document.visibilityState === 'visible' && (Date.now() - lastRefreshAt) >= minFocusRefreshGapMs) {
          refreshCsrfToken();
        }
      }

      document.addEventListener('visibilitychange', handleReturnToTab);
      window.addEventListener('focus', handleReturnToTab);
    })();
  </script>
 </body>
</html>
