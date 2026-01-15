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
   .page-bg {
			background-image: url('assets/media/images/2600x1200/bg-10.png');
		}
		.dark .page-bg {
			background-image: url('assets/media/images/2600x1200/bg-10-dark.png');
		}
  </style>
  <div class="flex items-center justify-center grow bg-center bg-no-repeat page-bg">
   <div class="kt-card max-w-[440px] w-full">
    <div action="#" class="kt-card-content p-10" id="check_email_form" method="post">
     <div class="flex flex-col items-center gap-2 lg:gap-3.5 py-4 lg:pt-5 lg:pb-10">
            @if($user->getConfig('avatar'))
                <img alt="image" class="rounded-full border-3 border-green-500 size-[140px] shrink-0" src="{{ asset('storage/'.$user->getConfig('avatar')) }}"/>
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
        @if ($errors->any())
            <div class="text-red-500 text-xs mb-3 text-left">
                {{ $errors->first('password') }}
            </div>
        @endif
      <br/>
     </div>

        <form action="{{ route('system.lock.unlock') }}" method="POST">
            @csrf

            <div class="flex items-center gap-2.5">
                <label class="text-xs font-bold text-gray-600 uppercase">Contraseña</label>
                <input type="password" name="password" class="kt-input" placeholder="Ingresa tu contraseña" autofocus required>
            </div>

            <div class="border-t border-border my-7.5"></div>

            <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
                <div class="flex flex-col justify-center gap-2"></div>
                
                <div class="flex items-center gap-2.5">
                    <a class="kt-btn kt-btn-outline" href="{{ route('logout') }}">
                    Cerrar sesión
                    </a>
                    <button type="submit" class="kt-btn kt-btn-primary">
                    Desbloquear
                    </button>
                </div>
            </div>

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
 </body>
</html>
