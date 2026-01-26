<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="{{ str_replace('_', '-', app()->getLocale()) }}>
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background">
@include('layouts.backend.partials.thememode')
  <!-- Page -->
  <style>
        .branded-bg {
                background-image:url({{ asset('assets/media/images/2600x1600/1.png') }});
        }
        .dark .branded-bg {
                background-image: url({{ asset('assets/media/images/2600x1600/1-dark.webp') }});
        }
  </style>
  <div class="grid lg:grid-cols-2 grow">
   <div class="flex justify-center items-center p-8 lg:p-10 order-2 lg:order-1">
    <div class="kt-card max-w-[380px] w-full">

      
        
  <div class="flex items-center justify-center grow bg-center bg-no-repeat page-bg">
   <div class="kt-card max-w-[380px] w-full" id="2fa_form">
    <form action="{{ route('2fa.enable') }}" class="kt-card-content flex flex-col gap-5 p-10" method="post">
        @csrf
     <center>{!! $qr_image !!}</center>
     <div class="text-center mb-2">
      <h3 class="text-lg font-medium text-mono mb-5">
       Configurar Autenticación de Dos Factores
      </h3>
      <div class="flex flex-col">
       <span class="text-sm text-secondary-foreground mb-1.5">
        Escanea el código QR con tu aplicación de autenticación (Google Authenticator, Authy, etc.).
       </span>
      </div>
     </div>
     <div class="flex flex-wrap justify-center gap-2.5">
        <div class="flex items-center justify-center gap-2 sm:gap-4" id="otp_container">
            @for($i = 0; $i < 6; $i++)
                <input type="text" 
                        name="code_{{ $i }}" 
                        maxlength="1" 
                        inputmode="numeric" 
                        class="auth-code-input kt-input focus:border-primary/50 focus:ring-4 focus:ring-primary/10 w-10 h-10 sm:w-12 sm:h-12 text-center text-lg font-bold border rounded-md shadow-sm outline-none transition-all"
                        placeholder="" 
                        autocomplete="off">
            @endfor
        </div>
        @error('code')
            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
        @enderror
     </div>
     <div class="flex items-center justify-center mb-2">
      <span class="text-2sm text-secondary-foreground me-1.5">
       O ingresa esta clave manualmente:
      </span>
     </div>
      <code>
       {{ $secret }}
      </code>
     <button type="submit" class="kt-btn kt-btn-primary">
       Verificar y Activar
     </button>
    </form>


    @php
        $isMandatory = filter_var(
            \App\Models\ConfiguracionSistema::getValor('security_2fa_required', false), 
            FILTER_VALIDATE_BOOLEAN
        );
        $mustLogout = $isMandatory && is_null(auth()->user()->two_factor_confirmed_at);
    @endphp
    <div class="mt-6 text-center" style="position: relative; top: -40px !important;">
        @if($mustLogout)
            {{-- CASO 1: OBLIGATORIO (No hay escape) --}}
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="kt-btn kt-btn-outline">Cancelar y Cerrar Sesión</button>
            </form>
            <p class="text-xs text-gray-400 mt-2">La autenticación de dos factores es requerida para usar este sistema.</p>
        @else
            {{-- CASO 2: OPCIONAL (Volver al perfil) --}}
            <a href="{{ route('profile.edit') }}" class="kt-btn kt-btn-outline">
                Cancelar y Volver
            </a>
        @endif
    </div>

   </div>
  </div>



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
    document.addEventListener('DOMContentLoaded', function() {
        const inputs = document.querySelectorAll('.auth-code-input');
        const form = inputs[0].closest('form');

        inputs.forEach((input, index) => {
            // 1. Manejo de Entrada (Escribir)
            input.addEventListener('input', (e) => {
                // Si escribió un número y hay siguiente input, enfocar el siguiente
                if (e.target.value.length === 1 && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                }
                
                // Si es el último y está lleno, podrías enviar el form automáticamente (opcional)
                // if (index === inputs.length - 1 && e.target.value.length === 1) form.submit();
            });

            // 2. Manejo de Teclas Especiales (Borrar / Flechas)
            input.addEventListener('keydown', (e) => {
                // Backspace: Si está vacío, mover al anterior
                if (e.key === 'Backspace' && e.target.value === '' && index > 0) {
                    inputs[index - 1].focus();
                }
            });

            // 3. Manejo de Pegado (Paste)
            input.addEventListener('paste', (e) => {
                e.preventDefault();
                const pasteData = e.clipboardData.getData('text').trim();
                
                // Verificar si son números
                if (!/^\d+$/.test(pasteData)) return;

                // Distribuir caracteres
                const chars = pasteData.split('');
                
                let currentIndex = index;
                chars.forEach(char => {
                    if (currentIndex < inputs.length) {
                        inputs[currentIndex].value = char;
                        inputs[currentIndex].focus();
                        currentIndex++;
                    }
                });
            });
        });
    });
</script>

 </body>
</html>
