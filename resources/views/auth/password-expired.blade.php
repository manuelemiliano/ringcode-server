<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}>
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background">
@include('layouts.backend.partials.thememode')
  <!-- Page -->
  <style>
   .branded-bg {
			background-image:url('{{ asset('assets/media/images/2600x1600/1.png') }}');
		}
		.dark .branded-bg {
			background-image: url('{{ asset('assets/media/images/2600x1600/1-dark.webp') }}');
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
        <button type="submit" class="kt-btn kt-btn-primary flex justify-center grow">
        Actualizar y Acceder
        </button>
      </div>

     </form>


    <form action="{{ route('logout') }}" method="POST">
            @csrf
        <div class="flex items-center justify-center gap-1 text-2sm">
        <span class="text-secondary-foreground">
        ¿Desea elegirla en otro momento?
        </span>
        <button type="submit" class="font-medium kt-link" href="html/demo1/authentication/classic/sign-in.html">
        Cerrar sesión
        </button>
        </div><br><br>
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
  <!-- End of Scripts -->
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
