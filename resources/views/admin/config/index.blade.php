@extends('layouts.backend.base')

@section('content')



<form action="{{ route('admin.config.update') }}" method="POST">
    @csrf
    @method('PUT')     

     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
        
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-2xl font-semibold leading-none text-mono mb1.5">
         Configuración del sistema
        </h1>
        <div class="flex items-center gap-2 text-sm font-medium">
         <span class="text-foreground font-medium">
          Realice las modificaciones que afectaran globalmente al sistema
         </span>
         <span class="size-0.75 bg-mono/50 rounded-full">
         </span>
         <span class="text-primary font-semibold kt-link-underlined kt-link-dashed blue">
          Sea cuidadoso
         </span>
        </div>
       </div>

       <div class="flex flex-col justify-center gap-2">
       </div>
       <div class="flex items-center gap-2.5">
       <button type="submit" class="kt-btn kt-btn-primary">
         Guardar Cambios
       </button>
       </div>
      </div>
     </div>

@foreach($groupedConfigs as $categoria => $configs)

     <div class="kt-container-fixed mt-6 not-last:border-b border-b-border">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         {{ $categoria }}
        </h1>
       </div>
      </div>
     </div>
     <br>

     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-5 lg:gap-7.5">

       @foreach($configs as $config)

         <div class="kt-card min-w-full">
          <div class="kt-card-header">

                            
                            {{-- CASO 1: BOOLEANO (Switch) --}}
                            @if($config->tipo_dato === 'boolean')

                                <div class="flex items-center gap-2">
                                    <input {{ $config->valor === 'true' || $config->valor === '1' ? 'checked' : '' }} id="{{ $config->clave }}" class="kt-switch kt-switch-sm" name="{{ $config->clave }}" type="checkbox" value="true">
                                    <label class="kt-label" id="label_{{ $config->clave }}">
                                    {{ ($config->valor === 'true' || $config->valor === '1') ? 'Activado' : 'Desactivado' }}
                                    </label>                                    
                                </div>
                                {{-- Script inline simple para cambiar el texto del switch --}}
                                <script>
                                    document.getElementById('{{ $config->clave }}').addEventListener('change', function() {
                                        document.getElementById('label_{{ $config->clave }}').innerText = this.checked ? 'Activado' : 'Desactivado';
                                    });
                                </script>

                            {{-- CASO 2: NUMÉRICO --}}
                            @elseif($config->tipo_dato === 'number')
                                <input type="number" name="{{ $config->clave }}" class="kt-input"  id="{{ $config->clave }}" value="{{ $config->valor }}"/>

                            {{-- CASO 3: ARRAY --}}
                            @elseif($config->tipo_dato === 'array')

                                        <input type="text" name="{{ $config->clave }}" id="{{ $config->clave }}" 
                                               class="kt-input"
                                               {{-- Convertimos Array JSON -> Texto separado por comas --}}
                                               value="{{ implode(', ', json_decode($config->valor, true) ?? []) }}"
                                               placeholder="valor1, valor2, valor3"/>

                            {{-- CASO 4: TEXTO (Default) --}}
                            @else
                                <input type="text" name="{{ $config->clave }}" id="{{ $config->clave }}" 
                                       class="kt-input" 
                                       value="{{ $config->valor }}">
                            @endif

          </div>
          <div class="kt-card-table kt-scrollable-x-auto pb-3">



            <div class="p-5 lg:p-7.5 lg:pt-7">
                <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-3">
                <a class="text-base font-medium leading-none text-mono hover:text-primary" href="html/demo1/account/members/team-info.html">
                {{ ucfirst(str_replace('_', ' ', $config->clave)) }}
                </a>
                <span class="text-sm text-secondary-foreground leading-5">
                {{ $config->descripcion }}
                </span>
                <span class="kt-badge kt-badge-outline">Key: {{ $config->clave }}</span>
                </div>
                </div>
            </div>          



          </div>
         </div>

        @endforeach 

      </div>
     </div>
     <!-- End of Container -->
@endforeach 

</form>

<br>
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
        
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-2xl font-semibold leading-none text-mono mb1.5">
         Limpiar cache
        </h1>
        <div class="flex items-center gap-2 text-sm font-medium">
         <span class="text-foreground font-medium">
            Si limpias solo las llaves específicas y los archivos del framework el sistema se actualiza, 
            pero las sesiones permanecen intactas protegiendo las llaves de sesión en Redis.
         </span>
        </div>
       </div>

       <div class="flex flex-col justify-center gap-2">
       </div>
       <div class="flex items-center gap-2.5">
        <form action="{{ route('admin.config.cache') }}" method="POST">
        @csrf
            <button type="submit" class="kt-btn kt-btn-destructive">
                Purgar Caché
            </button>
       </form>
       </div>
      </div>
     </div>

@endsection