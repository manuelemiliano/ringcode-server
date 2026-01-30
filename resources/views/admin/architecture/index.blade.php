@extends('layouts.backend.base')


@section('content')

     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Framedev Architect <span class="text-blue-600">v12</span>
        </h1>
        <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
         Mapa completo de infraestructura y relaciones Eloquent
        </div>
       </div>
       <div class="flex items-center gap-2.5">
        <a class="kt-btn kt-btn-outline" id="btnGenerate">
         Sincronizar Arquitectura
        </a>
       </div>
      </div>
     </div>




     <div class="kt-container-fixed">
      <!-- begin: grid -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">

       <div class="col-span-2">
        <div class="kt-card">
         <div class="kt-card-content lg:py-9">
            <div class="flex justify-center pb-5">
           
          
            <div id="loader" class="hidden absolute inset-0 z-50 flex flex-col items-center justify-center bg-white/80 backdrop-blur-sm">
                <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mb-4"></div>
                <p class="text-gray-800 font-medium">Actualizando diagrama completo...</p>
            </div>

            <div id="canvas-container" style="width: 100%; height: 100%; overflow: hidden;">
                <object id="architecture-svg" 
                        data="{{ asset('storage/full_flow_map.svg') }}?t={{ time() }}" 
                        type="image/svg+xml" 
                        style="width: 100%; height: 100%; pointer-events: all;">
                </object>
            </div>
          
        
            </div>
         </div>
        </div>
       </div>


      </div>
      <!-- end: grid -->
     </div>    



<script src="{{ asset('assets/js/svg-pan-zoom.min.js') }}"></script>
<script src="{{ asset('assets/js/sweetalert2@11.js') }}"></script>

<script>
    let panZoomInstance;

    function initPanZoom() {
        // Si ya existe una instancia, la destruimos antes de crear la nueva
        if (panZoomInstance) {
            panZoomInstance.destroy();
        }

        panZoomInstance = svgPanZoom('#architecture-svg', {
            zoomEnabled: true,
            controlIconsEnabled: true,
            fit: true,
            center: true,
            minZoom: 0.1,
            maxZoom: 20,
            mouseWheelZoomEnabled: true,
            // ESTA OPCIÓN ES CLAVE PARA EL ERROR DE INTERVENTION
            preventMouseEventsDefault: false 
        });
    }

    // Corregir el error de Intervention forzando el listener de la rueda
    document.getElementById('architecture-svg').addEventListener('wheel', function(e) {
        e.preventDefault();
    }, { passive: false });

    window.onload = function() {
        initPanZoom();
    };

    document.getElementById('btnGenerate').addEventListener('click', function() {
        Swal.fire({
            title: '¡Proceso Iniciado!',
            text: 'El motor de Python está generando el mapa completo...',
            icon: 'success',
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 4000
        });
        const loader = document.getElementById('loader');
        loader.classList.remove('hidden');

        fetch('{{ route("architecture.generate") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Content-Type': 'application/json' }
        })
        .then(response => response.json())
        .then(data => {
            // Recargar el objeto SVG
            setTimeout(() => {
                const svgObj = document.getElementById('architecture-svg');
                svgObj.data = svgObj.data.split('?')[0] + '?t=' + new Date().getTime();
                loader.classList.add('hidden');
                // Re-inicializar zoom tras carga
                setTimeout(initPanZoom, 500);
            }, 5000);
        });
    });
</script>

<style>
    /* Asegura que el texto del input sea siempre negro */
    #searchInput {
        color: #1a202c !important;
    }
    /* Estilo para los controles de zoom del propio SVG */
    .svg-pan-zoom-control {
        cursor: pointer;
        fill: #4a5568 !important;
    }
</style>
@endsection