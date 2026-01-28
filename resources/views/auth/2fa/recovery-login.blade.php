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
    <form action="{{ route('2fa.recovery.post') }}" class="kt-card-content flex flex-col gap-5 p-10" method="post">
        @csrf
     <img alt="image" style="width: 150px; display: block; margin: 0 auto; opacity: 0.4;" class="mb-2" src="{{ asset('assets/media/frame/codigo.svg') }}"/>
     <div class="text-center mb-2">
      <h3 class="text-lg font-medium text-mono mb-5">
       Modo de Recuperación
      </h3>
      <div class="flex flex-col">
       <span class="text-sm text-secondary-foreground mb-1.5">
        Ingresa un código de emergencia para verificar tu identidad.
       </span>
      </div>
     </div>
     <div class="flex flex-wrap justify-center gap-2.5">
        <div class="flex items-center justify-center gap-2 sm:gap-4" id="otp_container">
            <input type="text" name="recovery_code" 
                       class="auth-code-input kt-input focus:border-primary/50 focus:ring-4 focus:ring-primary/10 text-lg font-bold border rounded-md shadow-sm outline-none transition-all"
                       placeholder="xxxxx-xxxxx" required autofocus>
        </div>
                @error('recovery_code')
                    <p class="text-red-500 text-xs mt-2 text-center">{{ $message }}</p>
                @enderror
     </div>
     <div class="flex items-center justify-center mb-2">
      <span class="text-2sm text-secondary-foreground me-1.5">
       Si cuentas con tu dispositivo puedes usar un: <a href="{{ route('2fa.verify') }}" class="kt-link kt-link-underlined kt-link-dashed">código generado</a>
      </span>
     </div>
     <button type="submit" class="kt-btn kt-btn-primary">
       Verificar
     </button>
    </form>


    <div class="mt-6 text-center" style="position: relative; top: -40px !important;">
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="kt-btn kt-btn-outline">Cerrar Sesión</button>
        </form>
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
 </body>
</html>
