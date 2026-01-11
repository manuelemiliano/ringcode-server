@extends('layouts.backend.base')

@section('content')
<div class="kt-card max-w-2xl mx-auto">
    <div class="kt-card-header border-b border-gray-200 py-4 px-6">
        <h3 class="font-bold text-gray-800">
            {{ $permission->exists ? 'Editar Permiso' : 'Nuevo Permiso' }}
        </h3>
    </div>

    <form action="{{ $permission->exists ? route('admin.permissions.update', $permission->id) : route('admin.permissions.store') }}" method="POST">
        @csrf
        @if($permission->exists) @method('PUT') @endif

        <div class="p-6 space-y-6">
            
            <!-- Nombre -->
            <div>
                <label class="form-label required">Nombre del Permiso</label>
                <input type="text" name="name" id="name_input" class="form-control" value="{{ old('name', $permission->name) }}" required placeholder="Ej: Crear Reportes" />
                <div class="form-text">Nombre legible para mostrar en la lista.</div>
            </div>

            <!-- Slug (Auto-generado) -->
            <div>
                <label class="form-label required">Slug (Código)</label>
                <input type="text" name="slug" id="slug_input" class="form-control bg-gray-100" value="{{ old('slug', $permission->slug) }}" required placeholder="Ej: reports.create" />
                <div class="form-text">Identificador único para usar con @@can().</div>
            </div>

            <!-- Módulo (Datalist) -->
            <div>
                <label class="form-label required">Módulo</label>
                <input list="modules_list" type="text" name="module" class="form-control" value="{{ old('module', $permission->module) }}" required placeholder="Ej: Reportes" />
                <datalist id="modules_list">
                    @foreach($modules as $mod)
                        <option value="{{ $mod }}">
                    @endforeach
                </datalist>
                <div class="form-text">Agrupador para la matriz de roles.</div>
            </div>

            <!-- Descripción -->
            <div>
                <label class="form-label">Descripción</label>
                <textarea name="description" class="form-control" rows="2">{{ old('description', $permission->description) }}</textarea>
            </div>

            <!-- Auditable -->
            <div class="flex items-center gap-3 border p-4 rounded bg-gray-50">
                <input type="checkbox" name="auditable" id="chk_audit" class="form-checkbox h-5 w-5 text-blue-600 rounded" 
                    {{ old('auditable', $permission->auditable) ? 'checked' : '' }} value="1">
                <label for="chk_audit" class="cursor-pointer select-none">
                    <span class="block font-bold text-gray-700">Registrar en Auditoría</span>
                    <span class="block text-xs text-gray-500">Si se marca, cada vez que se use este permiso se guardará un log en MongoDB.</span>
                </label>
            </div>

        </div>

        <div class="kt-card-footer border-t border-gray-200 py-4 px-6 flex justify-end gap-3">
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-light">Cancelar</a>
            <button type="submit" class="btn btn-primary">
                {{ $permission->exists ? 'Actualizar' : 'Guardar' }}
            </button>
        </div>
    </form>
</div>

<script>
    // Auto-generar slug
    document.getElementById('name_input').addEventListener('input', function() {
        // Solo si estamos creando (no editando) para no romper links existentes
        @if(!$permission->exists)
            let val = this.value.toLowerCase();
            // Reemplazar espacios por puntos o guiones
            val = val.replace(/[^a-z0-9\s]/gi, '').replace(/\s+/g, '.');
            document.getElementById('slug_input').value = val;
        @endif
    });
</script>
@endsection