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
         
            
          
                <div id="loader" class="hidden absolute inset-0 z-50 flex flex-col items-center justify-center bg-white/80 backdrop-blur-sm">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mb-4"></div>
                    <p class="text-gray-800 font-medium">Actualizando diagrama completo...</p>
                </div>

                <div id="canvas-container" class="relative bg-white border border-gray-200 rounded-lg shadow-inner" style="width: 100%; height: 80vh; overflow: hidden; touch-action: none;">
 

                 <object id="architecture-svg" 
                        data="{{ $mapaUrl }}?t={{ time() }}" 
                        type="image/svg+xml" 
                        style="width: 100%; height: 100%; pointer-events: all;">
                 </object>
        
                 </div>
         
        </div>
       </div>


      </div>
      <!-- end: grid -->
     </div>    



<script src="{{ asset('assets/js/svg-pan-zoom.min.js') }}"></script>
        <!--Swal.fire({
            title: '¡Proceso Iniciado!',
            text: 'El motor de Python está generando el mapa completo...',
            icon: 'success',
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 4000
        });-->
<script>
    let panZoomInstance = null;
    // URL base de tu MinIO configurada en Laravel
    const s3Url = "{{ Storage::disk('s3')->url('architecture/full_flow_map.svg') }}";

    /**
     * Descarga el SVG de MinIO e inyecta el XML directamente en el DOM.
     * Esto evita los errores de 'documentElement' y problemas de Cross-Origin.
     */
async function loadAndInjectSvg(url) {
    const container = document.getElementById('canvas-container');
    const loader = document.getElementById('loader');

    // 1. Aseguramos que el loader sea visible al iniciar
    if (loader) loader.classList.remove('hidden');

    try {
        const response = await fetch(url + '?t=' + new Date().getTime());
        if (!response.ok) throw new Error("No se pudo descargar el SVG");
        
        const svgText = await response.text();
        
        // Inyectamos el XML
        container.innerHTML = svgText;

        const svgElement = container.querySelector('svg');
        if (svgElement) {
            svgElement.style.width = '100%';
            svgElement.style.height = '100%';
            svgElement.removeAttribute('width');
            svgElement.removeAttribute('height');
            
            initializeZoom(svgElement);
        }
    } catch (error) {
        console.error("Error al inyectar SVG:", error);
    } finally {
        // 2. IMPORTANTE: Solo ocultamos cuando todo el proceso terminó (éxito o error)
        if (loader) loader.classList.add('hidden');
    }
}

    function initializeZoom(element) {
        if (panZoomInstance) {
            panZoomInstance.destroy();
        }

        panZoomInstance = svgPanZoom(element, {
            zoomEnabled: true,
            controlIconsEnabled: true,
            fit: true,
            center: true,
            minZoom: 0.01,
            maxZoom: 100,
            mouseWheelZoomEnabled: true,
            preventMouseEventsDefault: true
        });
        console.log("✅ Zoom inicializado sobre SVG inyectado.");
    }

    /**
     * Lógica de Sincronización
     */
    function syncArchitecture() {
        const loader = document.getElementById('loader');
        loader.classList.remove('hidden');

        Swal.fire({
            title: '¡Proceso Iniciado!',
            text: 'El motor de Python está generando el mapa completo...',
            icon: 'success',
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 4000
        });

        fetch('{{ route("architecture.generate") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Content-Type': 'application/json' }
        })
        .then(response => response.json())
        .then(data => {
            let attempts = 0;
            const checkFile = setInterval(async () => {
                const timestampedUrl = s3Url + '?t=' + new Date().getTime();
                const res = await fetch(timestampedUrl, { method: 'HEAD' });
                
                if (res.ok) {
                    clearInterval(checkFile);
                    await loadAndInjectSvg(s3Url);
                    loader.classList.add('hidden');
                }
                
                if (++attempts > 15) {
                    clearInterval(checkFile);
                    loader.classList.add('hidden');
                }
            }, 2000);
        });
    }

    // Inicialización al cargar la página
    window.onload = () => loadAndInjectSvg(s3Url);

    document.getElementById('btnGenerate').addEventListener('click', syncArchitecture);
</script>

<style>
/* Forzar que los controles de zoom sean visibles y profesionales */
    .svg-pan-zoom-control {
        cursor: pointer;
        fill: #4a5568 !important; /* Gris oscuro para contraste */
        fill-opacity: 0.8;
    }
    .svg-pan-zoom-control:hover {
        fill: #2563eb !important; /* Azul Laravel al pasar el mouse */
        fill-opacity: 1;
    }
    
    /* Evitar que el contenedor colapse */
    #loader {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(255, 255, 255, 0.9); /* Fondo blanco semi-transparente */
            display: flex; /* Usamos display flex para centrar */
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 9999 !important; /* Por encima de TODO */
    }

    #loader.hidden {
        display: none !important;
    }
</style>
@endsection