@extends('layouts.backend.base')

@section('content')

    <!-- Container -->
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <h1 class="text-xl font-medium leading-none text-mono">
                    {{ $user->exists ? 'Editar Usuario: ' . $user->usuario : 'Nuevo Usuario' }}
                </h1>
                <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
                    Ingresa los datos para el nuevo usuario
                </div>
            </div>
        </div>
    </div>
    <!-- End of Container -->
    <!-- Container -->
    <form action="{{ $user->exists ? route('admin.users.update', $user->id) : route('admin.users.store') }}" method="POST">
        @csrf
        @if($user->exists) @method('PUT') @endif

        <div class="kt-container-fixed">
            <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
                <div class="flex flex-col justify-center gap-2">
                </div>
                <div class="flex items-center gap-2.5">
                    <a class="kt-btn kt-btn-outline" href="{{ route('admin.users.index') }}">
                        Cancelar
                    </a>
                    <button type="submit" class="kt-btn kt-btn-primary">
                        {{ $user->exists ? 'Actualizar Usuario' : 'Crear Usuario' }}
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
                                Nombres
                                </label>
                                <input class="kt-input" type="text" name="nombres" value="{{ old('nombres', $user->nombres) }}">
                            </div>
                        </div>

                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label flex items-center gap-1 max-w-56">
                                Apellido Paterno
                                </label>
                                <input class="kt-input" type="text" name="apellido_paterno" value="{{ old('apellido_paterno', $user->apellido_paterno) }}">
                            </div>
                        </div>

                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label flex items-center gap-1 max-w-56">
                                Nombre de Usuario (Login)
                                </label>
                                <input class="kt-input" type="text" name="usuario" value="{{ old('usuario', $user->usuario) }}">
                            </div>
                        </div>

                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label flex items-center gap-1 max-w-56">
                                Correo Electrónico
                                </label>
                                <input class="kt-input" type="text" name="correo" value="{{ old('correo', $user->correo) }}">
                            </div>
                        </div>

                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label flex items-center gap-1 max-w-56 {{ !$user->exists ? 'required' : '' }}">
                                Contraseña
                                </label>
                                <input {{ !$user->exists ? 'required' : '' }} class="kt-input" type="password" name="password" placeholder="{{ $user->exists ? 'Dejar vacío para no cambiar' : 'Generada por Admin' }}"">
                            </div>
                        </div>

                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label max-w-56" {{ !$user->exists ? 'required' : '' }}>Forzar Cambio</label>
                                <div class="grow">
                                    <label class="kt-label">
                                        <input 
                                                type="checkbox" name="must_change_password" class="kt-switch" type="checkbox" 
                                                value="1" {{ old('must_change_password', $user->must_change_password) ? 'checked' : '' }}
                                        />
                                        <span class="kt-form-description text-2sm">Obligar al usuario a cambiar la contraseña al iniciar sesión</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="w-full">
                            <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                <label class="kt-form-label flex items-center gap-1 max-w-56">
                                Estatus de la Cuenta
                                </label>
                                <select
                                    class="kt-select"
                                    data-kt-select="true"
                                    data-kt-select-placeholder="Seleccionar un estado inicial"
                                    name="cat_status"
                                    data-kt-select-config='{
                                        "optionsClass": "kt-scrollable overflow-auto max-h-[250px]"
                                    }'
                                    >
                                    @foreach($statuses as $status)
                                        <option value="{{ $status->id }}" {{ old('cat_status', $user->cat_status) == $status->id ? 'selected' : '' }}>
                                            {{ $status->etiqueta }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>


                <div class="kt-card">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">
                            Seleccione los roles asociados al usuario
                        </h3>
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
                                @php
                                    $allRoleIds = $roles->pluck('id')->toArray();
                                    $selectedRoles = old('roles', isset($userRoles) ? $userRoles : []);
                                    $allRolesSelected = count($allRoleIds) > 0 && empty(array_diff($allRoleIds, $selectedRoles));
                                @endphp
                                <input 
                                    class="kt-switch kt-switch-sm module-selector" 
                                    name="check" 
                                    type="checkbox"
                                    {{ $allRolesSelected ? 'checked' : '' }}
                                />
                            </label>
                        </div>
                    </div>


                    <div class="kt-card-content grid grid-cols-1 lg:grid-cols-2 gap-5 py-5 lg:py-7.5">
                    @foreach($roles as $role)
                        <div class="rounded-xl border border-border p-4 flex items-center justify-between gap-2.5">
                            <div class="flex items-center gap-3.5">
                                <div class="relative size-[45px] shrink-0">
                                    <div
                                        <i class="ki-filled ki-setting-2 text-3xl text-primary"></i>
                                    </div>
                                </div>
                                <div class="flex flex-col gap-1">
                                    <span class="flex items-center gap-1.5 leading-none font-medium text-sm text-mono">
                                        {{ $role->name }}
                                    </span>
                                    <span class="text-sm text-secondary-foreground">
                                        {{ $role->description ?? 'Sin descripción' }}
                                    </span>
                                </div>
                            </div>
                            <input  type="checkbox"
                                    class="kt-switch kt-switch-sm permission-item" 
                                    name="roles[]" 
                                    value="{{ $role->id }}"
                                    {{ in_array($role->id, old('roles', isset($userRoles) ? $userRoles : [])) ? 'checked' : '' }} 
                            />
                        </div>
                    @endforeach
                    </div>
                </div>         
            </div>
        </div>
    </form>
    <div style="height: 30px;"></div>










@if($user->exists)
 @if($user->two_factor_confirmed_at)

        <div class="kt-container-fixed">
            <div class="grid gap-5 lg:gap-7.5">
                <div class="kt-card">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">
                            Zona de Peligro 2FA
                        </h3>
                    </div>
                    <div class="kt-card-content grid gap-5 py-5 lg:py-7.5">
                        <div class="flex flex-wrap md:flex-nowrap items-center gap-6 md:gap-10">
                            <div class="flex flex-col gap-3">
                                <h2 class="text-xl font-semibold text-mono">
                                Eliminar 2FA del Usuario
                                </h2>
                                <p class="text-sm text-secondary-foreground leading-5.5">
                                Si el usuario perdió su dispositivo, puedes resetear su 2FA para que pueda configurarlo de nuevo.
                                </p>
                            </div>

                            {{-- Como estamos DENTRO del @if($user->exists), aquí $user->id SÍ tiene valor --}}
                            <form action="{{ route('admin.users.reset2fa', $user->id) }}" method="POST" onsubmit="return confirm('¿Resetear 2FA de este usuario?');">
                                @csrf
                                <button type="submit" class="kt-btn kt-btn-destructive">
                                    Resetear 2FA del Usuario
                                </button>
                            </form>             
                        </div>
                    </div>
                </div>         
            </div>
        </div>

 @endif
@endif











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