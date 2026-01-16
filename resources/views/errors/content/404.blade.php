     <!-- Container -->
     <div class="kt-container-fixed" id="contentContainer">
     </div>
     <!-- End of Container -->
     <div class="flex flex-col items-center justify-center h-[95%]">
      <div class="mb-10">
       <img alt="image" class="dark:hidden max-h-[160px]" src="{{ asset('assets/media/illustrations/19.svg') }}"/>
       <img alt="image" class="light:hidden max-h-[160px]" src="{{ asset('assets/media/illustrations/19-dark.svg') }}"/>
      </div>
      <span class="kt-badge kt-badge-primary kt-badge-outline mb-3">
       Error 404
      </span>
      <h3 class="text-2xl font-semibold text-mono text-center mb-2">
       La página que busca no existe
      </h3>
      <div class="text-base text-center text-secondary-foreground mb-10">
       La solicitud a la página no puede ser procesada por que no existe, verifique la URL o
       <a class="text-primary font-medium hover:text-primary" href="{{route('administracion.index')}}">
        vuelva al Inicio
       </a>
       .
      </div>
     </div>