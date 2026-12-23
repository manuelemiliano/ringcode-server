@extends('layouts.backend.base')

@section('content')
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Permisos
        </h1>
        <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
         Establecer las propiedaddes de los permisos
        </div>
       </div>
      </div>
     </div>
     <!-- End of Container -->
     <!-- Container -->
    <form action="{{ $permission->exists ? route('admin.permissions.update', $permission->id) : route('admin.permissions.store') }}" method="POST">
    @csrf
    @if($permission->exists) @method('PUT') @endif
     <div class="kt-container-fixed">
      <!-- begin: grid -->
      <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 lg:gap-7.5">
       <div class="col-span-2">
        <div class="flex flex-col gap-5 lg:gap-7.5">
         <div class="kt-card min-w-full">
          <div class="kt-card-header gap-2">
           <h3 class="kt-card-title">
            {{ $permission->exists ? 'Editar Permiso:' : 'Nuevo Permiso' }}
           </h3>
           <div class="flex items-center gap-3">
            <label class="kt-label">
             <input type="checkbox" 
                    name="auditable" 
                    id="chk_audit" 
                    class="kt-switch kt-switch-sm" 
                    {{ old('auditable', $permission->auditable) ? 'checked' : '' }}
                    value="1"
                />
             Auditar
            </label>
            @can('permissions.delegar')
            <label class="kt-label" title="Permite que un Titular de Área delegue este permiso a su personal adscrito desde el Organigrama">
             <input type="checkbox" 
                    name="es_delegable" 
                    id="chk_delegable" 
                    class="kt-switch kt-switch-sm" 
                    {{ old('es_delegable', $permission->es_delegable) ? 'checked' : '' }}
                    value="1"
                />
             Delegable
            </label>
            @endcan
            @can('audit.policies.manage')
                @php
                    $policyLinkUrl = ($permission->exists && isset($auditPolicy) && $auditPolicy instanceof \App\Models\AuditPolicy)
                        ? route('admin.auditoria.politicas.edit', $auditPolicy->id)
                        : route('admin.auditoria.politicas.index', $permission->exists ? ['permission_slug' => $permission->slug] : []);
                @endphp
                <a id="link_configure_audit_policy"
                   href="{{ $policyLinkUrl }}"
                   class="kt-btn kt-btn-xs kt-btn-outline {{ old('auditable', $permission->auditable) ? '' : 'hidden' }}"
                   title="Configurar política dinámica de captura para este permiso">
                    <i class="ki-filled ki-setting-2"></i>
                    Configurar política de captura
                </a>
            @endcan
           </div>
          </div>
          <div class="kt-card-content lg:py-7.5 py-5">
            <div class="kt-card-content grid gap-5">
                <div class="w-full">
                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                        Nombre del Permiso
                        </label>
                        <div class="flex flex-col tems-start grow gap-3 w-full">
                        <input type="text" name="name" id="name_input" class="kt-input" value="{{ old('name', $permission->name) }}" required/>
                        </div>
                    </div>
                </div>

                <div class="w-full">
                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                        Slug (Código)
                        </label>
                        <div class="flex flex-col tems-start grow gap-3 w-full">
                        <input value="{{ old('slug', $permission->slug) }}" type="text" name="slug" id="slug_input" class="kt-input"/>
                        </div>
                    </div>
                </div>

                <div class="w-full">
                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                        Módulo
                        </label>
                        <div class="flex flex-col tems-start grow gap-3 w-full">
                        <input list="modules_list" type="text" name="module" class="kt-input" value="{{ old('module', $permission->module) }}" required/>
                        <datalist id="modules_list">
                            @foreach($modules as $mod)
                                <option value="{{ $mod }}">
                            @endforeach
                        </datalist>
                        </div>
                    </div>
                </div>

                <div class="w-full">
                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                        Descripción
                        </label>
                        <div class="flex flex-col tems-start grow gap-3 w-full">
                        <textarea  name="description" class="kt-input" rows="6" style="height: 96px;">{{ old('description', $permission->description) }}</textarea>
                        </div>
                    </div>
                </div>


            </div>
           <div class="border-t border-border my-7.5">
           </div>

           <div class="flex justify-end">
            <div class="kt-container-fixed">
                <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
                    <div class="flex flex-col justify-center gap-2">
                    </div>
                    <div class="flex items-center gap-2.5">
                        <a class="kt-btn kt-btn-outline" href="{{ route('admin.permissions.index') }}">
                            Cancelar
                        </a>
                        <button type="submit" class="kt-btn kt-btn-primary">
                            {{ $permission->exists ? 'Actualizar' : 'Guardar' }}
                        </button>
                    </div>
                </div>
            </div>
           </div>

          </div>
         </div>
        </div>
       </div>
       <div class="col-span-1">
        <div class="flex flex-col gap-5 lg:gap-7.5">
         <div class="kt-card">
          <div class="kt-card-header">
           <div class="flex items-center flex-wrap lg:flex-nowrap gap-1.5">
            <h3 class="kt-card-title">
             Indicaciones
            </h3>
           </div>
          </div>
          <div class="kt-card-content flex flex-col gap-4">
           <div class="flex flex-col gap-1.5 text-2sm">
            <p class="text-sm text-secondary-foreground">
                <ol class="max-w-md space-y-1 text-body list-inside">
                    <li class="p-2 bg-gray-100 rounded-md"><span class="font-medium text-heading">Nombre:</span> Etiqueta descriptiva para identificar la función del permiso.</li>
                    <li class="p-2 bg-gray-100 rounded-md"><span class="font-medium text-heading">Slug:</span> Identificador único para validación en código y directivas @@can(). Clave única e inmutable utilizada para controlar el acceso en el código. Use puntos para definir jerarquías vgr: <code style="background-color: #f3f4f6; padding: 0.2rem 0.4rem; border-radius: 0.2rem;">modulo.seccion.accion</code>. Solo se permiten letras, números y puntos. No use espacios ni guiones.</li>
                    <li class="p-2 bg-gray-100 rounded-md"><span class="font-medium text-heading">Módulo:</span> Categoría para agrupar permisos por área funcional.</li>
                    <li class="p-2 bg-gray-100 rounded-md"><span class="font-medium text-heading">Auditoría:</span> Active esta casilla si requiere que el uso de este permiso quede registrado en el historial del sistema.</li>
                    <li class="p-2 bg-gray-100 rounded-md"><span class="font-medium text-heading">Delegable:</span> Active esta casilla si un Titular de Área puede delegar este permiso a su personal adscrito desde <strong>Organigrama → Gestionar accesos</strong>.</li>
                </ol>
            </p>
           </div>
          </div>
         </div>
        </div>
       </div>
      </div>
      <!-- end: grid -->
     </div>
     </form>
     <!-- End of Container -->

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
    // Sincronizar enlace directo a Política de Captura según switch Auditable
    const chkAudit = document.getElementById('chk_audit');
    const policyLink = document.getElementById('link_configure_audit_policy');
    if (chkAudit && policyLink) {
        const syncPolicyLink = function () {
            policyLink.classList.toggle('hidden', !chkAudit.checked);
        };
        chkAudit.addEventListener('change', syncPolicyLink);
        syncPolicyLink();
    }
</script>
@endsection