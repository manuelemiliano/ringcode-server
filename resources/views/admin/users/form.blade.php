@extends('layouts.backend.base')

@section('content')
<div class="kt-card max-w-4xl mx-auto">
    <div class="kt-card-header border-b border-gray-200 py-4 px-6">
        <h3 class="font-bold text-gray-800">
            {{ $user->exists ? 'Editar Usuario: ' . $user->usuario : 'Nuevo Usuario' }}
        </h3>
    </div>

    <form action="{{ $user->exists ? route('admin.users.update', $user->id) : route('admin.users.store') }}" method="POST">
        @csrf
        @if($user->exists) @method('PUT') @endif

        <div class="p-6 space-y-6">
            
            <!-- DATOS PERSONALES -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="form-label required">Nombres</label>
                    <input type="text" name="nombres" class="form-control" value="{{ old('nombres', $user->nombres) }}" required />
                </div>
                <div>
                    <label class="form-label required">Apellido Paterno</label>
                    <input type="text" name="apellido_paterno" class="form-control" value="{{ old('apellido_paterno', $user->apellido_paterno) }}" required />
                </div>
            </div>

            <!-- CUENTA -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="form-label required">Nombre de Usuario (Login)</label>
                    <input type="text" name="usuario" class="form-control" value="{{ old('usuario', $user->usuario) }}" required />
                </div>
                <div>
                    <label class="form-label required">Correo Electrónico</label>
                    <input type="email" name="correo" class="form-control" value="{{ old('correo', $user->correo) }}" required />
                </div>
            </div>

            <!-- SEGURIDAD Y ACCESO -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
                <div>
                    <label class="form-label {{ !$user->exists ? 'required' : '' }}">Contraseña</label>
                    <input type="password" name="password" class="form-control" 
                        {{ !$user->exists ? 'required' : '' }} 
                        placeholder="{{ $user->exists ? 'Dejar vacío para no cambiar' : 'Mínimo 8 caracteres' }}" />
                </div>
                
                <div>
                    <label class="form-label required">Estatus de la Cuenta</label>
                    <select name="cat_status" class="form-select">
                        @foreach($statuses as $status)
                            <option value="{{ $status->id }}" {{ old('cat_status', $user->cat_status) == $status->id ? 'selected' : '' }}>
                                {{ $status->etiqueta }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- ROLES (MULTI SELECT) -->
            <div>
                <label class="form-label mb-2 block font-bold text-gray-700">Asignación de Roles</label>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    @foreach($roles as $role)
                        <label class="flex items-center gap-3 p-3 border rounded-lg bg-white hover:border-blue-300 cursor-pointer transition">
                            <input type="checkbox" name="roles[]" value="{{ $role->id }}" 
                                class="form-checkbox h-5 w-5 text-blue-600 rounded"
                                {{ in_array($role->id, old('roles', isset($userRoles) ? $userRoles : [])) ? 'checked' : '' }}>
                            
                            <div>
                                <span class="block font-medium text-gray-800">{{ $role->name }}</span>
                                <span class="block text-xs text-gray-400">{{ $role->description ?? 'Sin descripción' }}</span>
                            </div>
                        </label>
                    @endforeach
                </div>
                <div class="form-text mt-2">El usuario heredará todos los permisos de los roles seleccionados.</div>
            </div>

        </div>

        <div class="kt-card-footer border-t border-gray-200 py-4 px-6 flex justify-end gap-3">
            <a href="{{ route('admin.users.index') }}" class="btn btn-light">Cancelar</a>
            <button type="submit" class="btn btn-primary">
                {{ $user->exists ? 'Actualizar Usuario' : 'Crear Usuario' }}
            </button>
        </div>
    </form>
</div>
@endsection