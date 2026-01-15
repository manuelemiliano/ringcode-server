@extends('layouts.backend.base')

@section('content')

{{-- CORRECCIÓN: Definimos la ruta de update pasando el ID del documento --}}
<form action="{{ $documento->exists ? route('admin.legal.update', $documento->id) : route('admin.legal.store') }}" method="POST">
    @csrf
    
    {{-- IMPORTANTE: Inyectar el método PUT si estamos editando --}}
    @if($documento->exists) 
        @method('PUT') 
    @endif

     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         {{ $documento->exists ? 'Editar Documento' : 'Nuevo Documento Legal' }}
        </h1>
        <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
         Administracion de documentos legales & avisos
        </div>
       </div>
       <div class="flex items-center gap-2.5">
        <div class="py-4 px-6 flex justify-end gap-3">
            <a href="{{ route('admin.legal.index') }}" class="kt-btn kt-btn-outline">Cancelar</a>
            <button type="submit" class="kt-btn kt-btn-primary">
                Guardar Borrador
            </button>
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
            <img alt="" class="size-[70px]" src="assets/media/brand-logos/cloud-one.svg">
             <span class="text-sm font-semibold text-mono">
              Cloud One
             </span>
            </img>
           </div>
           <div class="flex flex-col gap-5 lg:gap-7.5 grow">

            <div class="flex flex-wrap items-center justify-between gap-2">
             <div class="flex flex-col gap-1">
              <div class="flex items-center flex-wrap sm:flex-nowrap gap-2.5">
               <h2 class="text-2xl font-semibold text-mono">
                {{ $documento->exists ? old('nombre', $documento->nombre) : 'Documento sin nombre' }}
               </h2>
              </div>
              <p class="text-sm text-secondary-foreground">
               Creación de documentos legales
              </p>
             </div>
            </div>

         <div class="kt-card-content grid gap-5">

          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label flex items-center gap-1 max-w-56">
             Slug (URL)
            </label>
            <input 
                placeholder="Ej: Términos y Condiciones" 
                type="text" 
                name="nombre" 
                id="nombre_input" 
                class="kt-input" 
                value="{{ old('nombre', $documento->nombre) }}" 
                required
            />
           </div>
          </div>

          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label flex items-center gap-1 max-w-56">
             Slug (URL)
            </label>
            <input 
                type="text" 
                name="slug" 
                id="slug_input" 
                class="kt-input {{ $documento->exists ? 'bg-gray-100 cursor-not-allowed' : '' }}" 
                {{ $documento->exists ? 'readonly' : '' }} 
                value="{{ old('slug', $documento->slug) }}"
                required
            />
           </div>

           <div class="w-full">
                <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                    <label class="kt-form-label flex items-center gap-1 max-w-56">&nbsp;</label>
                    <span class="kt-form-description text-2sm">
                    {{ $documento->exists 
                    ? 'El slug no se puede cambiar porque ya está registrado.' 
                    : 'Se generará automáticamente al escribir el título, pero puedes editarlo manualmente.' }}
                    </span>
                </div>
           </div>
          </div>

          <div class="flex items-center flex-wrap gap-2.5">
           <label class="kt-form-label max-w-56">
            Tipo de Documento
           </label>
           <div class="grow">
            <select class="kt-select" data-kt-select="true" name="cat_tipo_documento" data-placeholder="Seleccionar tipo">
                <option></option>
                    @foreach($tipos as $tipo)
                        <option value="{{ $tipo->id }}" 
                            {{-- CORRECCIÓN: Agregar segundo parámetro a old() --}}
                            {{ old('cat_tipo_documento', $documento->cat_tipo_documento) == $tipo->id ? 'selected' : '' }}>
                            {{ $tipo->etiqueta }}
                        </option>
                    @endforeach
            </select>
           </div>
          </div>

          <div class="flex items-center flex-wrap gap-2.5">
           <label class="kt-form-label max-w-56">Es Obligatorio (Bloquea el sistema)</label>
           <div class="grow">
            <label class="kt-label">
             <input type="checkbox" name="obligatorio" class="kt-switch" type="checkbox" value="1" checked>
            </label>
           </div>
          </div>
         </div>


           </div>
          </div>
         </div>
        </div>
       </div>

      <div class="col-span-2">
       <div class="kt-card">
        <div class="kt-card-header">
         <h3 class="kt-card-title">
          Roles Afectados (Audiencia)
         </h3>
        </div>
        <div class="kt-card-content grid grid-cols-1 lg:grid-cols-2 gap-5 py-5 lg:py-7.5">

         @foreach($roles as $role)
         <div class="rounded-xl border border-border p-4 flex items-center justify-between gap-2.5">
          <div class="flex items-center gap-3.5">
           <i class="ki-filled ki-user-tick text-3xl"></i>
           <div class="flex flex-col gap-1">
            <span class="flex items-center gap-1.5 leading-none font-medium text-sm text-mono">
             {{ $role->name }}
            </span>
            <span class="text-sm text-secondary-foreground">
             {{ $role->description }}
            </span>
           </div>
          </div>
          <input {{ in_array($role->id, old('roles', $selectedRoles)) ? 'checked' : '' }} class="kt-switch kt-switch-sm" type="checkbox" name="roles[]" value="{{ $role->id }}">
         </div>
         @endforeach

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
        <div class="kt-card rounded-xl">
                {{-- PASAMOS EL VALOR DE LA VERSIÓN SI EXISTE --}}
                <x-easy-mde 
                    name="contenido" 
                    id="contenido_legal" 
                    :value="old('contenido', $version->contenido ?? '')" 
                />
        </div>
       </div>
      </div>
      <!-- end: grid -->
     </div>
     <!-- End of Container -->
</form>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // ... (código del EasyMDE) ...

        // LÓGICA DE SLUG AUTOMÁTICO
        const nameInput = document.getElementById('nombre_input');
        const slugInput = document.getElementById('slug_input');
        
        // Verificamos si el input de slug NO tiene el atributo readonly
        // Esto significa que estamos en modo "Crear Nuevo"
        if (!slugInput.hasAttribute('readonly')) {
            
            nameInput.addEventListener('input', function() {
                // Solo auto-generamos si el usuario no ha escrito manualmente en el slug
                // O forzamos siempre (comportamiento estándar de CMS)
                
                let val = this.value.toLowerCase();
                val = val.normalize("NFD").replace(/[\u0300-\u036f]/g, "") // Quitar acentos
                         .replace(/[^a-z0-9\s-]/g, '') // Quitar caracteres especiales
                         .replace(/\s+/g, '-')         // Espacios a guiones
                         .replace(/-+/g, '-');         // Evitar guiones dobles
                
                slugInput.value = val;
            });
        }
    });
</script>

@endsection