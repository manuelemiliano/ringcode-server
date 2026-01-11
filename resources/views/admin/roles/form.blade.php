@extends('layouts.backend.base')

@section('content')
<div class="kt-card max-w-4xl mx-auto">
    <div class="kt-card-header border-b border-gray-200 py-4 px-6">
        <h3 class="font-bold text-gray-800">
            {{ $role->exists ? 'Editar Rol: ' . $role->name : 'Crear Nuevo Rol' }}
        </h3>
    </div>

    <form action="{{ $role->exists ? route('admin.roles.update', $role->id) : route('admin.roles.store') }}" method="POST">
        @csrf
        @if($role->exists) @method('PUT') @endif

        <div class="p-6 space-y-6">
            <!-- 1. Datos Generales -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="form-label required">Nombre del Rol</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $role->name) }}" required placeholder="Ej: Gerente de Ventas" />
                </div>
                <div>
                    <label class="form-label">Descripción</label>
                    <input type="text" name="description" class="form-control" value="{{ old('description', $role->description) }}" placeholder="Breve descripción..." />
                </div>
            </div>

            <div class="separator separator-dashed my-6"></div>

            <!-- 2. Matriz de Permisos -->
            <div>
                <h4 class="font-bold text-gray-700 mb-4 flex items-center gap-2">
                    <span class="bg-blue-100 text-blue-600 p-1 rounded"><i class="fa fa-shield-alt text-sm"></i></span>
                    Permisos del Sistema
                </h4>

                <div class="grid grid-cols-1 gap-6">
                    @foreach($permissionGroups as $module => $groupPermissions)
                        <div class="border border-gray-200 rounded-lg p-4 bg-gray-50/50">
                            <!-- Título del Módulo (Select All) -->
                            <div class="flex items-center justify-between mb-3 pb-2 border-b border-gray-200">
                                <span class="font-bold text-gray-800 uppercase text-xs tracking-wider">{{ $module }}</span>
                                <label class="flex items-center gap-2 cursor-pointer text-xs text-blue-600 hover:text-blue-800">
                                    <input type="checkbox" class="form-checkbox rounded text-blue-600 focus:ring-blue-500 w-4 h-4 module-selector" />
                                    Seleccionar todo
                                </label>
                            </div>

                            <!-- Lista de Permisos -->
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                @foreach($groupPermissions as $perm)
                                    <label class="flex items-start gap-3 p-2 hover:bg-white rounded transition cursor-pointer border border-transparent hover:border-gray-200">
                                        <input type="checkbox" name="permissions[]" value="{{ $perm->id }}"
                                            class="form-checkbox rounded text-blue-600 focus:ring-blue-500 w-4 h-4 mt-1 permission-item"
                                            {{ in_array($perm->id, old('permissions', $permissions)) ? 'checked' : '' }}
                                        />
                                        <div>
                                            <span class="block text-sm font-medium text-gray-700">{{ $perm->name }}</span>
                                            <span class="block text-xs text-gray-400">{{ $perm->description }}</span>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="kt-card-footer border-t border-gray-200 py-4 px-6 flex justify-end gap-3">
            <a href="{{ route('admin.roles.index') }}" class="btn btn-light">Cancelar</a>
            <button type="submit" class="btn btn-primary">
                {{ $role->exists ? 'Actualizar Rol' : 'Guardar Rol' }}
            </button>
        </div>
    </form>
</div>

<!-- Script para "Seleccionar todo" por módulo -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const selectors = document.querySelectorAll('.module-selector');
        
        selectors.forEach(selector => {
            selector.addEventListener('change', function() {
                // Buscar el contenedor padre
                const moduleContainer = this.closest('.border');
                // Buscar todos los checkboxes de permisos dentro de este módulo
                const permissions = moduleContainer.querySelectorAll('.permission-item');
                
                permissions.forEach(p => p.checked = this.checked);
            });
        });
    });
</script>
@endsection