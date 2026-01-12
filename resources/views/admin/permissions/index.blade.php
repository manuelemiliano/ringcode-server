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
         Gestión de Permisos
        </h1>
       </div>
       <div class="flex items-center gap-2.5">
        <!-- Botón Crear -->
        {{-- Usamos la sintaxis explícita de IF para evitar confusiones de caché --}}
        @if(auth()->user()->can('permissions.create'))
        <a class="kt-btn kt-btn-primary" href="{{ route('admin.permissions.create') }}">
         + Nuevo Permiso
        </a>
        @endif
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
          Permisos registrados:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">
           <label class="kt-input">
            <i class="ki-filled ki-magnifier">
            </i>
            <input data-kt-datatable-search="#kt_datatable_permissions" placeholder="Buscar permiso..." type="text" value=""/>
           </label>
          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false"  id="kt_datatable_permissions">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[300px]" data-kt-datatable-column="name">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Permiso
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="users">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Slug (Código)
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="description">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Módulo
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="date">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Auditable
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
<script>
    'use strict';
    var KTPermissionsTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_permissions');
            if (!datatableEl) return;

            var datatable = new KTDataTable(datatableEl, {
                apiEndpoint: '{{ route("admin.permissions.data") }}',
                requestMethod: 'GET',
                search: {
                    delay: 400,
                    key: 'search'
                },
                mapResponse: function (response) { return response; },
                columns: {
                    name: {
                        title: 'Permiso',
                        render: function (value, row) {
                            return `<div class="flex flex-col"><span class="font-bold text-gray-800">${value}</span><span class="text-gray-400 text-xs">${row.description}</span></div>`;
                        }
                    },
                    slug: { title: 'Slug', render: function(val){ return `<code class="bg-gray-100 text-pink-600 px-2 py-1 rounded text-xs">${val}</code>`; } },
                    module: { title: 'Módulo' },
                    auditable: {
                        title: 'Auditable',
                        render: function (val) {
                            return val 
                                ? '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Sí</span>'
                                : '<span class="text-gray-300 text-xs">No</span>';
                        }
                    },
                    actions: {
                        title: 'Acciones',
                        render: function(value, row) {
                            var editUrl = "{{ route('admin.permissions.edit', 0) }}".replace('/0', '/' + row.id);
                            var deleteUrl = "{{ route('admin.permissions.destroy', 0) }}".replace('/0', '/' + row.id);
                            var csrfToken = '{{ csrf_token() }}';

                            return `
                                <div class="flex justify-end items-center gap-2">
                                    <a href="${editUrl}" class="group p-2 rounded-md hover:bg-blue-50 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                    </a>
                                    <form action="${deleteUrl}" method="POST" onsubmit="return confirm('¿Eliminar permiso?');" class="inline-block m-0">
                                        <input type="hidden" name="_token" value="${csrfToken}">
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button type="submit" class="group p-2 rounded-md hover:bg-red-50 transition">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                        </button>
                                    </form>
                                </div>`;
                        }
                    }
                },
                pageSize: 10,
            });

            // BÚSQUEDA MANUAL (ENTER)
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_permissions"]');
            if (searchInput) {
                searchInput.addEventListener('keyup', function (e) {
                    if (e.key === 'Enter' || e.keyCode === 13) {
                        datatable.search(e.target.value);
                    }
                });
            }
        };
        return { init: function () { init(); } };
    })();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { KTPermissionsTable.init(); });
    } else {
        setTimeout(function() { KTPermissionsTable.init(); }, 100);
    }
</script>
@endsection