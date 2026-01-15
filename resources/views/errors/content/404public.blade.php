<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">
@include('layouts.backend.partials.head')
 <body class="antialiased flex h-full text-base text-foreground bg-background dark:bg-coal-500">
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
  <!-- Main -->
  <div class="flex items-center justify-center grow h-full">
   <div class="flex flex-col items-center">
    <div class="mb-16">
       <img alt="image" class="dark:hidden max-h-[160px]" src="assets/media/illustrations/19.svg"/>
       <img alt="image" class="light:hidden max-h-[160px]" src="assets/media/illustrations/19-dark.svg"/>
    </div>
    <span class="kt-badge kt-badge-primary kt-badge-outline mb-3">
     Error 404
    </span>
    <h3 class="text-2xl font-semibold text-mono text-center mb-2">
     La página que busca no existe
    </h3>
    <div class="text-base text-center text-secondary-foreground mb-10">
     La solicitud a la página no puede ser procesada por que no existe, verifique la URL o
     <a class="text-primary font-medium hover:text-primary" href="{{route('public.index')}}">
      vuelva al Inicio
     </a>
    </div>
   </div>
  </div>
  <!-- End of Main -->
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
