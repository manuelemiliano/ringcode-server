@extends('layouts.backend.base')

@section('content')

     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Documentos
        </h1>
        <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
         Administracion de documentos legales & avisos
        </div>
       </div>
       <div class="flex items-center gap-2.5">
        <div class="py-4 px-6 flex justify-end gap-3">


            {{-- Solo mostramos botón Publicar si es Borrador --}}
            @if($ultimaVersion->estatus->catalogo === 'DOC_BORRADOR')
                @can('legal.publish')
                    <button type="button" class="kt-btn kt-btn-primary" onclick="confirmPublish()">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Publicar esta Versión
                    </button>
                @endcan
            @endif

            @can('legal.edit')
                {{-- ESCENARIO A: Es un Borrador -> Botón Editar --}}
                @if($ultimaVersion->estatus->catalogo === 'DOC_BORRADOR')
                    <a href="{{ route('admin.legal.edit', $legal->id) }}" class="kt-btn kt-btn-outline">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        Editar Borrador
                    </a>
                
                {{-- ESCENARIO B: Está Publicado/Obsoleto -> Botón Nueva Versión --}}
                @else
                    <form action="{{ route('admin.legal.new_version', $legal->id) }}" method="POST" style="display: inline;">
                        @csrf
                        <button type="submit" class="kt-btn kt-btn-primary">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                            </svg>
                            Crear Nueva Versión
                        </button>
                    </form>
                @endif
            @endcan


        </div>
       </div>
      </div>
     </div>
     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <!-- begin: grid -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">
        
       <div class="col-span-2">
        <div class="kt-card">
         <div class="kt-card-content lg:py-7.5">
          <div class="flex flex-wrap gap-7.5">
           <div class="flex flex-col gap-3 items-center justify-center size-[140px] rounded-xl ring-1 ring-border bg-secondary-transparent">
            <img alt="" class="size-[140px]" src="{{ asset('assets/media/patterns/document.svg') }}">
            </img>
           </div>
           <div class="flex flex-col gap-5 lg:gap-7.5 grow">

            <div class="flex flex-wrap items-center justify-between gap-2">
             <div class="flex flex-col gap-1">
              <div class="flex items-center flex-wrap sm:flex-nowrap gap-2.5">
               <h2 class="text-2xl font-semibold text-mono">
                {{ $legal->nombre }}
               </h2>
              </div>
              <p class="text-sm text-secondary-foreground">
               {{ $legal->tipo->etiqueta }}
              </p>


                <span class="text-gray-500 text-sm">Versión: <strong>{{ $ultimaVersion->version }}</strong></span>

                @if($ultimaVersion->estatus->catalogo === 'DOC_BORRADOR')
                    <span class="badge badge-light-warning">Borrador (No visible a usuarios)</span>
                @else
                    <span class="badge badge-light-success">Publicado</span>
                @endif

             </div>
            </div>
           </div>
          </div>
         </div>
        </div>
       </div>

       <div class="col-span-2">
        <style>
            .upgrade-bg {
            background-image: url('assets/media/images/2600x1200/bg-14.png');
            }
            .dark .upgrade-bg {
            background-image: url('assets/media/images/2600x1200/bg-14-dark.png');
            }
        </style>
        <div class="kt-card rounded-xl"  style="padding:20px;">
            <!-- 
                Aquí inyectamos el HTML generado por Parsedown.
                Usamos la clase 'markdown-body' para estilos (definidos abajo) 
            -->
            <div class="markdown-body text-gray-800 leading-relaxed space-y-4">
                {!! $htmlContent !!}
            </div>
        </div>
       </div>


       <div class="col-span-2 lg:col-span-1 flex">
        <div class="kt-card grow">
         <div class="kt-card-content pt-4 pb-3">

            <div class="bg-white p-4 rounded">
                <h4 class="text-base font-medium text-mono hover:text-primary mb-px">Audiencia (Roles)</h4>
                <div class="flex flex-wrap gap-1">
                    @foreach($legal->roles as $rol)
                        <span class="kt-badge kt-badge-outline">{{ $rol->name }}</span>
                    @endforeach
                </div>
            </div>

         </div>
        </div>
       </div>
       <div class="col-span-2 lg:col-span-1 flex">
        <div class="kt-card grow">
         <div class="kt-card-content lg:7.5">
            <div class="bg-white p-4 rounded">
                <h4 class="text-base font-medium text-mono hover:text-primary mb-px">Detalles Técnicos</h4>
                <p class="text-base font-smedium text-mono hover:text-primary">Slug: <code class="text-pink-600">{{ $legal->slug }}</code></p>
                <p class="text-base font-smedium text-mono hover:text-primary">Obligatoriedad: {{ $legal->obligatorio ? 'Sí (Bloquea pantalla)' : 'No (Opcional)' }}</p>
                <p class="text-base font-smedium text-mono hover:text-primary">Creado: {{ $legal->created_at->format('d/m/Y H:i') }}</p>
            </div>
         </div>
        </div>
       </div>

      </div>
      <!-- end: grid -->
     </div>
     <!-- End of Container -->

    <!-- FORMULARIO OCULTO GENÉRICO PARA PUBLICAR -->
    <form id="form_publish" action="{{ route('admin.legal.publish', $legal->id) }}" method="POST" style="display: none;">
        @csrf
    </form>

    <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_publish_confirm">
        <div class="kt-modal-content max-w-2xl mx-auto max-w-[500px]">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">Confirmar publicación</h3>
            <button type="button" class="kt-modal-close" aria-label="Close modal" data-kt-modal-dismiss="#modal">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>
        <div class="kt-modal-body">
            <div class="rounded-lg bg-muted w-full grow h-[200px]">


                <div class="kt-card p-5 lg:p-7.5 lg:pt-7">
                    <div class="flex flex-col gap-4">
                        <div class="flex flex-col gap-3">
                        <a class="text-base font-medium leading-none text-mono hover:text-primary" href="#">
                        ¿Publicar documento?
                        </a>
                        <span class="text-sm text-secondary-foreground leading-5">
                        ¿Estás seguro de que deseas publicar este documento?.
                        </span>
                        </div>
                    </div>
                </div>


            </div>
        </div>
        <div class="kt-modal-footer">
            <div></div>
            <div class="flex gap-4">
            <button class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="#modal_publish_confirm">
                Cancel
            </button>
            <button class="kt-btn" onclick="submitPublish()">
                Publicar
            </button>
            </div>
        </div>
        </div>
    </div>

<!-- Estilos básicos para que el Markdown se vea bien -->
<style>
    .markdown-body h1 { font-size: 2em; font-weight: 800; margin-bottom: 0.5em; border-bottom: 1px solid #eee; padding-bottom: 0.3em; }
    .markdown-body h2 { font-size: 1.5em; font-weight: 700; margin-top: 1em; margin-bottom: 0.5em; }
    .markdown-body h3 { font-size: 1.25em; font-weight: 600; margin-top: 1em; }
    .markdown-body ul { list-style-type: disc; padding-left: 2em; margin-bottom: 1em; }
    .markdown-body ol { list-style-type: decimal; padding-left: 2em; margin-bottom: 1em; }
    .markdown-body p { margin-bottom: 1em; }
    .markdown-body blockquote { border-left: 4px solid #dfe2e5; padding-left: 1em; color: #6a737d; }
    .markdown-body table { width: 100%; border-collapse: collapse; margin-bottom: 1em; }
    .markdown-body th, .markdown-body td { border: 1px solid #dfe2e5; padding: 6px 13px; }
    .markdown-body th { background-color: #f6f8fa; font-weight: bold; }
</style>

<script>
        // --- LÓGICA DE ELIMINACIÓN ---
    
    const publishModal = document.getElementById('modal_publish_confirm');
    const publishForm = document.getElementById('form_publish');

    function confirmPublish(url) {
        // 2. Mostrar el modal
		const modal = KTModal.getInstance(publishModal);
		modal?.show();
    }

    function submitPublish() {
        // 3. Enviar el formulario
        publishForm.submit();
    }
    
    // --- FIN LÓGICA DE ELIMINACIÓN --- 

</script>

@endsection