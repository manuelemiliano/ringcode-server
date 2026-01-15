<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">
@include('layouts.backend.partials.head')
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
  <div class="grid lg:grid-cols-2 grow">
   <div class="flex justify-center items-center p-8 lg:p-10 order-2 lg:order-1">
    <div class="kt-card max-w-[370px] w-full">

        <!-- BLOQUE DE ERRORES GENERALES -->
        @if ($errors->any())
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4 text-sm">
                <strong class="font-bold">¡Ups! Algo salió mal:</strong>
                <ul class="mt-1 list-disc list-inside">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                </ul>
                </div>
        @endif        
        
     <form action="{{ route('password.update') }}" method="POST" class="kt-card-content flex flex-col gap-5 p-10" id="reset_password_change_password_form">
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">
      <div class="text-center">
       <h3 class="text-lg font-medium text-mono">
        Cambiar contraseña
       </h3>
       <span class="text-sm text-secondary-foreground">
        Ingrese su nueva contraseña
       </span>
      </div>
      <div class="flex flex-col gap-1">
       <label class="kt-form-label text-mono">
        Nueva Contraseña
       </label>
       <label class="kt-input" data-kt-toggle-password="true">
        <input  type="password" id="password" name="password" 
                placeholder="Ingrese su nueva contraseña"/>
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
        @error('password')
            <span class="text-xs text-red-500 mt-1">{{ $message }}</span>
        @enderror
      </div>
      <div class="flex flex-col gap-1">
       <label class="kt-form-label font-normal text-mono">
        Confirme su nueva contraseña
       </label>
       <label class="kt-input" data-kt-toggle-password="true">
        <input  type="password" id="password_confirmation" name="password_confirmation"  
                placeholder="Re-enter a new Password"/>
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
      <button type="submit" class="kt-btn kt-btn-primary flex justify-center grow">
       Restablecer Contraseña
      </button>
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
       Secure Access Portal
      </h3>
      <div class="text-base font-medium text-secondary-foreground">
       A robust authentication gateway ensuring
       <br/>
       secure
       <span class="text-mono font-semibold">
        efficient user access
       </span>
       to the Metronic
       <br/>
       Dashboard interface.
      </div>
     </div>
    </div>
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
 </body>
</html>
