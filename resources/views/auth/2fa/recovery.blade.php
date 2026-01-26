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

      
        <div class="kt-card-content flex flex-col gap-5 p-10">     
        <div class="flex items-center justify-center grow bg-center bg-no-repeat page-bg">
        <div class="kt-card max-w-[380px] w-full" id="2fa_form">

            <img alt="image" class="dark:hidden mb-2" src="{{ asset('assets/media/illustrations/21.svg') }}"/>
            <img alt="image" class="light:hidden mb-2" src="{{ asset('assets/media/illustrations/21-dark.svg') }}"/>

            <div class="text-center mb-2">
            <h3 class="text-lg font-medium text-mono mb-5">
            ¡2FA Activado!
            </h3>
            <div class="flex flex-col">
            <span class="text-sm text-secondary-foreground mb-1.5">
                Guarda estos códigos de recuperación en un lugar seguro. Si pierdes tu teléfono, son la única forma de acceder a tu cuenta.
            </span>
            </div>
            </div>
            <div class="flex flex-wrap justify-center gap-2.5">
            @foreach($codes as $code)
            <code>
            {{ $code }}
            </code>
            @endforeach
            </div><br>

            <div class="kt-modal-footer">
              <div></div>
              <div class="flex gap-4">
                <button onclick="window.print()" class="kt-btn kt-btn-secondary">
                    Imprimir / PDF
                </button>
                <a href="{{ route('administracion.index') }}" class="kt-btn">
                    Continuar
                </a>
              </div>
            </div>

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
