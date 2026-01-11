@extends('layouts.backend.base')

@section('content')
<div class="grid w-full space-y-5">
  <div class="kt-card">
    <div class="kt-card-header min-h-16 border-b border-gray-200 py-4 px-6 flex items-center justify-between">
        <h3 class="font-bold text-gray-800">Catálogo de Permisos</h3>
        
        <div class="flex gap-4">
            <input type="text" placeholder="Buscar permiso..." class="kt-input px-3 py-2 border rounded-md text-sm sm:w-64" data-kt-datatable-search="#kt_datatable_permissions"/>
            
            <!-- Botón Crear -->
            {{-- Usamos la sintaxis explícita de IF para evitar confusiones de caché --}}
            @if(auth()->user()->can('permissions.create'))
                   <div class="flex items-center gap-2.5">
                        <a class="kt-btn kt-btn-primary" href="{{ route('admin.permissions.create') }}">
                        + Nuevo Permiso
                        </a>
                    </div>
            @endif
        </div>
    </div>
    
    <div id="kt_datatable_permissions" class="kt-card-table" data-kt-datatable-page-size="10">
      <div class="kt-table-wrapper kt-scrollable overflow-auto">
        <table class="kt-table w-full text-left border-collapse" data-kt-datatable-table="true">
          <thead class="bg-gray-50 text-gray-500 font-semibold">
            <tr>
              <th scope="col" class="p-4 min-w-[200px]" data-kt-datatable-column="name">Permiso</th>
              <th scope="col" class="p-4" data-kt-datatable-column="slug">Slug (Código)</th>
              <th scope="col" class="p-4" data-kt-datatable-column="module">Módulo</th>
              <th scope="col" class="p-4 text-center" data-kt-datatable-column="auditable">Auditable</th>
              <th scope="col" class="p-4 text-end" data-kt-datatable-column="actions">Acciones</th>
            </tr>
          </thead>
          <tbody class="text-gray-600"></tbody>
        </table>
      </div>
      <!-- Paginación igual que en Roles (puedes copiar el bloque div.kt-datatable-toolbar) -->
      <div class="kt-datatable-toolbar flex justify-between items-center p-4 border-t border-gray-200">
        <div class="kt-datatable-length flex items-center text-sm text-gray-500">
          Mostrar <select class="kt-select kt-select-sm w-16 mx-2 border rounded p-1" name="perpage"></select>
        </div>
        <div class="kt-datatable-info flex items-center gap-4">
          <span data-kt-datatable-info="true" class="text-sm text-gray-500"></span>
          <div class="kt-datatable-pagination flex gap-1" data-kt-datatable-pagination="true"></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
    'use strict';
    var KTPermissionsTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_permissions');
            if (!datatableEl) return;

            new KTDataTable(datatableEl, {
                apiEndpoint: '{{ route("admin.permissions.data") }}',
                requestMethod: 'GET',
                search: { delay: 400 },
                mapResponse: function (response) { return response; },
                columns: {
                    name: {
                        title: 'Permiso',
                        render: function (value, row) {
                            return `<div class="flex flex-col">
                                        <span class="font-bold text-gray-800">${value}</span>
                                        <span class="text-gray-400 text-xs">${row.description}</span>
                                    </div>`;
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
        };
        return { init: function () { init(); } };
    })();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { KTPermissionsTable.init(); });
    } else {
        KTPermissionsTable.init();
    }
</script>
@endsection