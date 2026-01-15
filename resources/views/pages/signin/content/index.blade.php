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
        background-image: url("{{ asset('assets/media/images/2600x1600/1.png') }}");
    }
    .dark .branded-bg {
        background-image: url("{{ asset('assets/media/images/2600x1600/1-dark.png') }}");
    }
</style>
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
       <input id="remember" name="remember" class="kt-checkbox kt-checkbox-sm" name="check" type="checkbox" value="1"/>
       <span class="kt-checkbox-label">
        Recordar sesión
       </span>
      </label>
      <button type="submit" class="kt-btn kt-btn-primary flex justify-center grow">
       Ingresar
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
   @include('layouts.backend.partials.toast')
 </body>
</html>
