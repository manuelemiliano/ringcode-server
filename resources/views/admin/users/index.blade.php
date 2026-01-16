@extends('layouts.backend.base')

@section('content')
     <!-- Container -->
     <div class="kt-container-fixed" id="contentContainer">
     </div>
     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Directorio de Usuarios
        </h1>
       </div>
       <div class="flex items-center gap-2.5">
        <!-- Botón Crear -->
        {{-- Usamos la sintaxis explícita de IF para evitar confusiones de caché --}}
        @can('users.create')
        <a class="kt-btn kt-btn-primary" href="{{ route('admin.users.create') }}">
           <i class="ki-filled ki-plus-circle"></i> 
           Nuevo Usuario
        </a>
        @endcan
       </div>
      </div>
     </div>
     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="grid gap-5 lg:gap-7.5">
       <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex-wrap gap-2">
         <h3 class="kt-card-title text-sm">
          Roles registrados:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">
           <label class="kt-input">
            <i class="ki-filled ki-magnifier">
            </i>
            <input data-kt-datatable-search="#kt_datatable_users" placeholder="Buscar ..." type="text"/>
           </label>
          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false"  id="kt_datatable_users">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[300px]" data-kt-datatable-column="name">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Usuario
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="roles">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Roles
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="status">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Estatus
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="created_at">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Alta
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="actions">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Acciones
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
             </tr>
            </thead>
            <tbody class="text-gray-600"></tbody>
           </table>
          </div>
          <div class="kt-card-footer justify-center md:justify-between flex-col md:flex-row gap-5 text-secondary-foreground text-sm font-medium">
           <div class="flex items-center gap-2 order-2 md:order-1">
            Mostrar
            <select class="kt-select w-16" data-kt-datatable-size="true" data-kt-select="" name="perpage">
            </select>
            por página
           </div>
           <div class="flex items-center gap-4 order-1 md:order-2">
            <span data-kt-datatable-info="true">
            </span>
            <div class="kt-datatable-pagination" data-kt-datatable-pagination="true">
            </div>
           </div>
          </div>
         </div>
        </div>
       </div>
      </div>
     </div>
     <!-- End of Container -->

    <!-- FORMULARIO OCULTO GENÉRICO PARA ELIMINAR -->
    <form id="delete_form_generic" action="" method="POST" style="display: none;">
        @csrf
        @method('DELETE')
    </form>

    <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_delete_confirm">
        <div class="kt-modal-content max-w-[400px] w-full">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">Confirmar eliminación</h3>
            <button type="button" class="kt-modal-close" aria-label="Close modal" data-kt-modal-dismiss="#modal">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>
        <div class="kt-modal-body">
            <div class="rounded-lg bg-muted w-full grow h-[200px]">


                <div class="kt-card p-5 lg:p-7.5 lg:pt-7">
                    <div class="flex flex-col gap-4">
                        <div class="flex items-center justify-between gap-2">
                        <svg class="h-6 w-6 text-red-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <div class="kt-menu" data-kt-menu="true">
                        </div>
                        </div>
                        <div class="flex flex-col gap-3">
                        <a class="text-base font-medium leading-none text-mono hover:text-primary" href="#">
                        ¿Eliminar registro?
                        </a>
                        <span class="text-sm text-secondary-foreground leading-5">
                        ¿Estás seguro de que deseas eliminar este registro? Esta acción no se puede deshacer y podría afectar datos relacionados.
                        </span>
                        </div>
                    </div>
                </div>


            </div>
        </div>
        <div class="kt-modal-footer">
            <div></div>
            <div class="flex gap-4">
            <button class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="#modal_delete_confirm">
                Cancel
            </button>
            <button class="kt-btn" onclick="submitDelete()">
                Eliminar
            </button>
            </div>
        </div>
        </div>
    </div>

<script>
    'use strict';
    var KTUsersTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_users');
            if (!datatableEl) return;

            // 1. Inicializar la Tabla
            var datatable = new KTDataTable(datatableEl, {
                apiEndpoint: '{{ route("admin.users.data") }}',
                requestMethod: 'GET',
                search: {
                    delay: 400,
                    key: 'search' // Importante: Esto le dice que mande ?query=valor
                },
                mapResponse: function (response) { return response; },
                columns: {
                    // ... (Tus columnas se mantienen igual que antes) ...
                    name: {
                        title: 'Usuario',
                        render: function (value, row) {
                            var avatarHtml = '';
                            if (row.avatar) {
                                avatarHtml = `<img src="{{ asset('storage') }}/${row.avatar}" class="w-10 h-10 rounded-full object-cover">`;
                            } else {
                                var initials = value.charAt(0).toUpperCase();
                                avatarHtml = `<div style="font-size:2em; color:blue;" class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center font-bold">${initials}</div>`;
                            }
                            return `
                                <div class="flex items-center gap-3">
                                    ${avatarHtml}
                                    <div class="flex flex-col">
                                        <span class="text-gray-800 font-semibold text-sm hover:text-blue-600 cursor-pointer">${value}</span>
                                        <span class="text-gray-400 text-xs">${row.email}</span>
                                    </div>
                                </div>`;
                        }
                    },
                    roles: {
                        title: 'Roles',
                        render: function (value, row) {
                            if (!row.roles || row.roles.length === 0) return '<span class="text-gray-300 text-xs">-</span>';
                            var html = '';
                            row.roles.forEach(function(role) {
                                html += `<span class="mt-2 kt-badge kt-badge-primary kt-badge-outline rounded-[30px]"><span class="kt-badge-dot size-1.5"></span>${role.name}</span>`;
                            });
                            return html;
                        }
                    },
                    status: {
                        title: 'Estatus',
                        render: function (val, row) {
                            var color = 'bg-gray-100 text-gray-800';
                            if(val.includes('Activo')) color = 'bg-green-100 text-green-800';
                            if(val.includes('Suspendido') || val.includes('Bloqueado')) color = 'bg-red-100 text-red-800';
                            return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${color}">${val}</span>`;
                        }
                    },
                    created_at: { title: 'Alta' },
                    actions: {
                        title: 'Acciones',
                        render: function(value, row) {
                            if (row.is_me) return '<span class="kt-badge kt-badge-outline kt-badge kt-badge-outline kt-badge-primary">Tu cuenta</span>';
                            var editUrl = "{{ route('admin.users.edit', 0) }}".replace('/0', '/' + row.id);
                            var deleteUrl = "{{ route('admin.users.destroy', 0) }}".replace('/0', '/' + row.id);
                            var csrfToken = '{{ csrf_token() }}';
                            var auditUrl = "{{ route('admin.auditoria.index') }}" + "?user_id=" + row.id;
                            return `
                                <div class="flex justify-end items-center gap-2">
                                    <a href="${auditUrl}" class="group p-2 rounded-md hover:bg-yellow-50 transition" title="Ver Actividad">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </a>
                                    <a href="${editUrl}" class="group p-2 rounded-md hover:bg-blue-50 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                    </a>
                                    <!-- Botón Eliminar (Llamada al Modal) -->
                                    <button class="btn btn-icon btn-sm btn-light-danger" onclick="confirmDelete('${deleteUrl}')">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                    </button>
                                </div>`;
                        }
                    }
                },
                pageSize: 10,
            });

            // 2. LOGICA DE BUSQUEDA MANUAL (Solo Enter)
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_users"]');
            
            if (searchInput) {
                searchInput.addEventListener('keyup', function (e) {
                    // CAMBIO 2: Validar si la tecla presionada es ENTER (Código 13)
                    if (e.key === 'Enter' || e.keyCode === 13) {
                        datatable.search(e.target.value);
                    }
                });
            }

            // --- Fin Corrección ---

            isInitialized = true;
        };
        return { init: function () { init(); } };
    })();

    // --- LÓGICA DE ELIMINACIÓN ---
    
    const deleteModal = document.getElementById('modal_delete_confirm');
    const deleteForm = document.getElementById('delete_form_generic');

    function confirmDelete(url) {
        // 1. Asignar la URL al formulario oculto
        deleteForm.action = url;
        
        // 2. Mostrar el modal
		const modal = KTModal.getInstance(deleteModal);
		modal?.show();
    }

    function submitDelete() {
        // 3. Enviar el formulario
        deleteForm.submit();
    }
    
    // --- FIN LÓGICA DE ELIMINACIÓN --- 

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { KTUsersTable.init(); });
    } else {
        KTUsersTable.init();
    }
</script>
@endsection