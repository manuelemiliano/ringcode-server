@extends('layouts.backend.base')

@section('content')

    <!-- Container -->
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <h1 class="text-xl font-medium leading-none text-mono">
                    {{ $role->exists ? 'Editar Rol: ' . $role->name : 'Crear nuevo rol' }}
                </h1>
                <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
                    Relaciona lor permisos a los que tendrá acceso el rol
                </div>
            </div>
        </div>
    </div>
    <!-- End of Container -->
    <!-- Container -->
    <form action="{{ $role->exists ? route('admin.roles.update', $role->id) : route('admin.roles.store') }}" method="POST">
        @csrf
        @if($role->exists) @method('PUT') @endif

        <div class="kt-container-fixed">
            <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
                <div class="flex flex-col justify-center gap-2">
                </div>
                <div class="flex items-center gap-2.5">
                    <a class="kt-btn kt-btn-outline" href="{{ route('admin.roles.index') }}">
                        Cancelar
                    </a>
                    <button type="submit" class="kt-btn kt-btn-primary">
                        {{ $role->exists ? 'Actualizar Rol' : 'Guardar Rol' }}
                    </button>
                </div>
            </div>
        </div>

        <div class="kt-container-fixed">
            
        
            <div class="grid gap-5 lg:gap-7.5">
                <div class="kt-card pb-2.5">
                    <div class="kt-card-header" id="basic_settings">
                        <h3 class="kt-card-title">
                        Datos generales
                        </h3>
                    </div>
                    <div class="kt-card-content grid gap-5">
                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label flex items-center gap-1 max-w-56">
                                Nombre del Rol
                                </label>
                                <input class="kt-input" type="text" name="name" value="{{ old('name', $role->name) }}">
                            </div>
                        </div>
                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label flex items-center gap-1 max-w-56">
                                Descripción
                                </label>
                                <input class="kt-input" type="text" name="description" value="{{ old('description', $role->description) }}">
                            </div>
                        </div>
                    </div>
                </div>
             @foreach($permissionGroups as $module => $groupPermissions)
                <div class="kt-card">

                    <div class="kt-card-header">
                        <h3 class="kt-card-title">
                            Permisos para {{ $module }}
                        </h3>
                        @php
                            // 1. Extraemos solo los IDs de los permisos de este módulo actual
                            $groupIDs = $groupPermissions->pluck('id')->toArray();
                            
                            // 2. Verificamos si todos los IDs de este grupo están presentes en el array de permisos del rol
                            // Utilizamos array_diff: si no hay diferencias, es porque todos están seleccionados.
                            $allSelected = count($groupIDs) > 0 && empty(array_diff($groupIDs, old('permissions', $permissions)));
                        @endphp
                        <div class="flex items-center gap-2">
                            <label class="group text-2sm font-medium inline-flex items-center gap-2">
                                <span class="inline-flex items-center gap-2">
                                    Seleccionar todo
                                    <span class="group-has-checked:hidden">
                                        Off
                                    </span>
                                    <span class="hidden group-has-checked:inline">
                                        On
                                    </span>
                                </span>
                                <input 
                                    class="kt-switch kt-switch-sm module-selector" 
                                    name="check" 
                                    type="checkbox"
                                    {{ $allSelected ? 'checked' : '' }}
                                />
                            </label>
                        </div>
                    </div>


                    <div class="kt-card-content grid grid-cols-1 lg:grid-cols-2 gap-5 py-5 lg:py-7.5">
                    @foreach($groupPermissions as $perm)
                        <div class="rounded-xl border border-border p-4 flex items-center justify-between gap-2.5">
                            <div class="flex items-center gap-3.5">
                                <div class="relative size-[45px] shrink-0">
                                    <div
                                        <i class="ki-filled ki-setting-2 text-3xl text-primary"></i>
                                    </div>
                                </div>
                                <div class="flex flex-col gap-1">
                                    <span class="flex items-center gap-1.5 leading-none font-medium text-sm text-mono">
                                        {{ $perm->name }}
                                    </span>
                                    <span class="text-sm text-secondary-foreground">
                                        {{ $perm->description }}
                                    </span>
                                </div>
                            </div>
                            <input  type="checkbox"
                                    class="kt-switch kt-switch-sm permission-item" 
                                    name="permissions[]" 
                                    value="{{ $perm->id }}"
                                    {{ in_array($perm->id, old('permissions', $permissions)) ? 'checked' : '' }} 
                            />
                        </div>
                    @endforeach
                    </div>
                </div>
            @endforeach            
            </div>
        </div>
    </form>
    <!-- End of Container -->
    <!-- Script para "Seleccionar todo" por módulo -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const selectors = document.querySelectorAll('.module-selector');

        selectors.forEach(selector => {
            selector.addEventListener('change', function () {
                // 1. Buscamos el contenedor 'kt-card' que envuelve a todo el módulo
                const moduleContainer = this.closest('.kt-card');
                
                // 2. Buscamos los checkboxes de permisos SOLO dentro de este contenedor
                const permissions = moduleContainer.querySelectorAll('.permission-item');

                // 3. Aplicamos el estado del selector a todos los hijos
                permissions.forEach(p => {
                    p.checked = this.checked;
                });
            });
        });
    });
</script>
@endsection