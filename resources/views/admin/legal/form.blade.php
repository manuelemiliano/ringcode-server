@extends('layouts.backend.base')

@section('content')
<div class="kt-card max-w-5xl mx-auto">
    <div class="kt-card-header border-b border-gray-200 py-4 px-6">
        <h3 class="font-bold text-gray-800">
            {{ $documento->exists ? 'Editar Documento' : 'Nuevo Documento Legal' }}
        </h3>
    </div>

{{-- CORRECCIÓN: Definimos la ruta de update pasando el ID del documento --}}
    <form action="{{ $documento->exists ? route('admin.legal.update', $documento->id) : route('admin.legal.store') }}" method="POST">
        @csrf
        
        {{-- IMPORTANTE: Inyectar el método PUT si estamos editando --}}
        @if($documento->exists) 
            @method('PUT') 
        @endif
        
        <div class="p-6 space-y-6">
            
            <!-- SECCIÓN 1: METADATOS -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="form-label required">Título del Documento</label>
                    <input type="text" name="nombre" id="nombre_input" class="form-control" value="{{ old('nombre', $documento->nombre) }}" required placeholder="Ej: Términos y Condiciones" />
                </div>
                <div>
                    <label class="form-label required">Slug (URL)</label>
                                        <input type="text" 
                           name="slug" 
                           id="slug_input" 
                           class="form-control {{ $documento->exists ? 'bg-gray-100 cursor-not-allowed' : '' }}" 
                           value="{{ old('slug', $documento->slug) }}" 
                           required 
                           {{-- CONDICIÓN: Si existe (es edición), se bloquea. Si es nuevo, se permite escribir --}}
                           {{ $documento->exists ? 'readonly' : '' }} 
                    />
                </div>
                <div class="form-text">
                    {{ $documento->exists 
                        ? 'El slug no se puede cambiar porque ya está registrado.' 
                        : 'Se generará automáticamente al escribir el título, pero puedes editarlo manualmente.' }}
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="form-label required">Tipo de Documento</label>
                    <select name="cat_tipo_documento" class="form-select" data-control="select2" data-placeholder="Seleccionar tipo">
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
                <div class="flex items-center pt-6">
                    <label class="flex items-center cursor-pointer">
                        <input type="checkbox" name="obligatorio" class="form-checkbox h-5 w-5 text-blue-600 rounded" value="1" checked>
                        <span class="ml-3 text-gray-700 font-medium">Es Obligatorio (Bloquea el sistema)</span>
                    </label>
                </div>
            </div>

            <!-- SECCIÓN 2: AUDIENCIA (ROLES) -->
            <div>
                <label class="form-label required mb-2">Roles Afectados (Audiencia)</label>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 p-4 bg-gray-50 rounded border border-dashed border-gray-300">
                    @foreach($roles as $role)
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="roles[]" value="{{ $role->id }}" 
                                class="form-checkbox h-4 w-4 text-blue-600 rounded"
                                {{ in_array($role->id, old('roles', $selectedRoles)) ? 'checked' : '' }}>
                            <span class="text-sm text-gray-600">{{ $role->name }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="form-text">El documento solo aparecerá a los usuarios con estos roles.</div>
            </div>

            <div class="separator separator-dashed my-4"></div>

            <!-- SECCIÓN 3: CONTENIDO -->
            <div>
                <label class="form-label required mb-2">Contenido del Documento</label>
                
                {{-- PASAMOS EL VALOR DE LA VERSIÓN SI EXISTE --}}
                <x-easy-mde 
                    name="contenido" 
                    id="contenido_legal" 
                    :value="old('contenido', $version->contenido ?? '')" 
                />
            </div>

        </div>

        <div class="kt-card-footer border-t border-gray-200 py-4 px-6 flex justify-end gap-3">
            <a href="{{ route('admin.legal.index') }}" class="btn btn-light">Cancelar</a>
            <button type="submit" class="btn btn-primary">
                Guardar Borrador
            </button>
        </div>
    </form>
</div>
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