<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">
 <head><base href="../../../../../">
  <title>
   Metronic - Tailwind CSS Change Password
  </title>
  <meta charset="utf-8"/>
  <meta content="follow, index" name="robots"/>
  <link href="https://127.0.0.1:8001/metronic-tailwind-html/demo1/authentication/branded/reset-password/change-password" rel="canonical"/>
  <meta content="width=device-width, initial-scale=1, shrink-to-fit=no" name="viewport"/>
  <meta content="Change password page, powered by Tailwind CSS" name="description"/>
  <meta content="@keenthemes" name="twitter:site"/>
  <meta content="@keenthemes" name="twitter:creator"/>
  <meta content="summary_large_image" name="twitter:card"/>
  <meta content="Metronic - Tailwind CSS Change Password" name="twitter:title"/>
  <meta content="Change password page, powered by Tailwind CSS" name="twitter:description"/>
  <meta content="assets/media/app/og-image.png" name="twitter:image"/>
  <meta content="https://127.0.0.1:8001/metronic-tailwind-html/demo1/authentication/branded/reset-password/change-password" property="og:url"/>
  <meta content="en_US" property="og:locale"/>
  <meta content="website" property="og:type"/>
  <meta content="@keenthemes" property="og:site_name"/>
  <meta content="Metronic - Tailwind CSS Change Password" property="og:title"/>
  <meta content="Change password page, powered by Tailwind CSS" property="og:description"/>
  <meta content="assets/media/app/og-image.png" property="og:image"/>
  <link href="assets/media/app/apple-touch-icon.png" rel="apple-touch-icon" sizes="180x180"/>
  <link href="assets/media/app/favicon-32x32.png" rel="icon" sizes="32x32" type="image/png"/>
  <link href="assets/media/app/favicon-16x16.png" rel="icon" sizes="16x16" type="image/png"/>
  <link href="assets/media/app/favicon.ico" rel="shortcut icon"/>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <link href="assets/vendors/apexcharts/apexcharts.css" rel="stylesheet"/>
  <link href="assets/vendors/keenicons/styles.bundle.css" rel="stylesheet"/>
  <link href="assets/css/styles.css" rel="stylesheet"/>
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
   .branded-bg {
			background-image:url('assets/media/images/2600x1600/1.png');
		}
		.dark .branded-bg {
			background-image: url('assets/media/images/2600x1600/1-dark.png');
		}
  </style>
    <!-- Notificaciones Toast -->
    @include('layouts.backend.partials.toast')
  <div class="grid lg:grid-cols-2 grow">
   <div class="flex justify-center items-center p-8 lg:p-10 order-2 lg:order-1">
    <div class="kt-card max-w-[370px] w-full">
     <form action="{{ route('password.expired.update') }}" method="POST" class="kt-card-content flex flex-col gap-5 p-10" method="post">
      @csrf
      <div class="text-center">
       <h3 class="text-lg font-medium text-mono">
        Contraseña Expirada
       </h3>
       <span class="text-sm text-secondary-foreground">
        Su contraseña ha expirado
            <p class="text-sm text-gray-500 mt-2">
                Por políticas de seguridad, su contraseña tiene una vigencia de 
                <strong>{{ \App\Models\ConfiguracionSistema::getValor('security_password_lifetime') }} días</strong>. 
                Debe actualizarla para continuar.
            </p>
       </span>
      </div>
      <div class="flex flex-col gap-1">
       <label class="kt-form-label text-mono">
        Contraseña Actual
       </label>
       <label class="kt-input" data-kt-toggle-password="true">
        <input type="password" name="current_password" required placeholder="Ingrese su contraseña actual" value=""/>
        <div class="kt-btn kt-btn-sm kt-btn-ghost kt-btn-icon bg-transparent! -me-1.5" data-kt-toggle-password-trigger="true">
         <span class="kt-toggle-password-active:hidden">
          <i class="ki-filled ki-eye text-muted-foreground">
          </i>
         </span>
         <span class="hidden kt-toggle-password-active:block">
          <i class="ki-filled ki-eye-slash text-muted-foreground">
          </i>
         </span>
        </div>
       </label>
      </div>
      <div class="flex flex-col gap-1">
       <label class="kt-form-label text-mono">
        Nueva Contraseña
       </label>
       <label class="kt-input" data-kt-toggle-password="true">
        <input type="password" name="password" required placeholder="Ingrese su nuena contraseña" value=""/>
        <div class="kt-btn kt-btn-sm kt-btn-ghost kt-btn-icon bg-transparent! -me-1.5" data-kt-toggle-password-trigger="true">
         <span class="kt-toggle-password-active:hidden">
          <i class="ki-filled ki-eye text-muted-foreground">
          </i>
         </span>
         <span class="hidden kt-toggle-password-active:block">
          <i class="ki-filled ki-eye-slash text-muted-foreground">
          </i>
         </span>
        </div>
       </label>
      </div>
      <div class="flex flex-col gap-1">
       <label class="kt-form-label font-normal text-mono">
        Confirmar Nueva
       </label>
       <label class="kt-input" data-kt-toggle-password="true">
        <input type="password" name="password_confirmation" required placeholder="Reingrese su nueva contraseña" value=""/>
        <div class="kt-btn kt-btn-sm kt-btn-ghost kt-btn-icon bg-transparent! -me-1.5" data-kt-toggle-password-trigger="true">
         <span class="kt-toggle-password-active:hidden">
          <i class="ki-filled ki-eye text-muted-foreground">
          </i>
         </span>
         <span class="hidden kt-toggle-password-active:block">
          <i class="ki-filled ki-eye-slash text-muted-foreground">
          </i>
         </span>
        </div>
       </label>
      </div>




<!-- LISTA DE REQUISITOS -->
<div class="mt-4 p-4 bg-gray-50 rounded-md border border-gray-200">
    <h4 class="text-xs font-bold text-gray-500 uppercase mb-3">Requisitos de seguridad:</h4>
    
    <ul class="space-y-2 text-sm text-gray-500">
        
        {{-- 1. Longitud (Siempre activo) --}}
        <li id="rule_length" class="flex items-center gap-2 transition-colors duration-300">
            <!-- Icono X (Rojo) -->
            <svg class="icon-x w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            <!-- Icono Check (Verde - Oculto por defecto) -->
            <svg class="icon-check w-4 h-4 text-green-500 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
            <span>Mínimo {{ $policies['min_length'] }} caracteres</span>
        </li>

        {{-- 2. Mayúsculas --}}
        @if($policies['uppercase'])
        <li id="rule_upper" class="flex items-center gap-2 transition-colors duration-300">
            <svg class="icon-x w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            <svg class="icon-check w-4 h-4 text-green-500 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
            <span>Al menos una letra mayúscula</span>
        </li>
        @endif

        {{-- 3. Minúsculas --}}
        @if($policies['lowercase'])
        <li id="rule_lower" class="flex items-center gap-2 transition-colors duration-300">
            <svg class="icon-x w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            <svg class="icon-check w-4 h-4 text-green-500 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
            <span>Al menos una letra minúscula</span>
        </li>
        @endif

        {{-- 4. Números --}}
        @if($policies['numbers'])
        <li id="rule_number" class="flex items-center gap-2 transition-colors duration-300">
            <svg class="icon-x w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            <svg class="icon-check w-4 h-4 text-green-500 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
            <span>Al menos un número</span>
        </li>
        @endif

        {{-- 5. Símbolos --}}
        @if($policies['symbols'])
        <li id="rule_symbol" class="flex items-center gap-2 transition-colors duration-300">
            <svg class="icon-x w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            <svg class="icon-check w-4 h-4 text-green-500 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
            <span>Al menos un símbolo (!@#$)</span>
        </li>
        @endif

        {{-- 6. Coincidencia (Confirmación) --}}
        <li id="rule_match" class="flex items-center gap-2 transition-colors duration-300">
            <svg class="icon-x w-4 h-4 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            <svg class="icon-check w-4 h-4 text-green-500 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
            <span>Las contraseñas coinciden</span>
        </li>
    </ul>
</div>





      <div class="flex items-center gap-2.5">
        <a href="{{ route('logout') }}" class="kt-btn kt-btn-outline">
        Cerrar sesión
        </a>
        <button type="submit" class="kt-btn kt-btn-primary flex justify-center grow">
        Actualizar y Acceder
        </button>
      </div>

     </form>
    </div>
   </div>
   <div class="lg:rounded-xl lg:border lg:border-border lg:m-5 order-1 lg:order-2 bg-top xxl:bg-center xl:bg-cover bg-no-repeat branded-bg">
    <div class="flex flex-col p-8 lg:p-16 gap-4">
     <a href="html/demo1.html">
      <img class="h-[28px] max-w-none" src="assets/media/app/mini-logo.svg"/>
     </a>
     <div class="flex flex-col gap-3">
      <h3 class="text-2xl font-semibold text-mono">
       Acceso seguro al portal
      </h3>
      <div class="text-base font-medium text-secondary-foreground">
       Una robusta puerta de enlace que garantiza un acceso
       <br/>
       seguro
       <span class="text-mono font-semibold">
        y eficiente a los usuarios
       </span>
       al panel administrativo
       <br/>
       del sistema.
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
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // 1. Obtener Elementos
        const passwordInput = document.querySelector('input[name="password"]');
        const confirmInput = document.querySelector('input[name="password_confirmation"]');
        
        // 2. Definir Reglas Activas (Vienen de Blade)
        const policies = @json($policies);

        // 3. Función para alternar estado (Rojo/Verde)
        const toggleStatus = (elementId, isValid) => {
            const el = document.getElementById(elementId);
            if (!el) return; // Si la regla está desactivada en BD, el elemento no existe

            const iconX = el.querySelector('.icon-x');
            const iconCheck = el.querySelector('.icon-check');

            if (isValid) {
                // Estado VÁLIDO (Verde)
                iconX.classList.add('hidden');
                iconCheck.classList.remove('hidden');
                el.classList.remove('text-gray-500');
                el.classList.add('text-green-600', 'font-medium');
            } else {
                // Estado INVÁLIDO (Rojo/Gris)
                iconX.classList.remove('hidden');
                iconCheck.classList.add('hidden');
                el.classList.remove('text-green-600', 'font-medium');
                el.classList.add('text-gray-500');
            }
        };

        // 4. Función de Validación Principal
        const validatePassword = () => {
            const val = passwordInput.value;
            const confirmVal = confirmInput.value;

            // A. Longitud
            toggleStatus('rule_length', val.length >= policies.min_length);

            // B. Mayúsculas
            if (policies.uppercase) {
                toggleStatus('rule_upper', /[A-Z]/.test(val));
            }

            // C. Minúsculas
            if (policies.lowercase) {
                toggleStatus('rule_lower', /[a-z]/.test(val));
            }

            // D. Números
            if (policies.numbers) {
                toggleStatus('rule_number', /[0-9]/.test(val));
            }

            // E. Símbolos
            if (policies.symbols) {
                // Busca cualquier caracter que NO sea letra ni número
                toggleStatus('rule_symbol', /[^A-Za-z0-9]/.test(val));
            }

            // F. Coincidencia
            // Solo valida si hay algo escrito y coinciden
            toggleStatus('rule_match', val.length > 0 && val === confirmVal);
        };

        // 5. Escuchar eventos
        if (passwordInput) passwordInput.addEventListener('input', validatePassword);
        if (confirmInput) confirmInput.addEventListener('input', validatePassword);
    });
</script>
  <!-- End of Scripts -->
 </body>
</html>
