@extends('layouts.backend.base')

@section('content')

<div class="grid w-full space-y-5">
  <div class="kt-card">
    <div class="kt-card-header min-h-16 border-b border-gray-200 py-4 px-6 flex items-center justify-between">
        <h3 class="font-bold text-gray-800">Gestión de Roles</h3>
        
        <div class="flex gap-4">
            <!-- Input de Búsqueda -->
            <input type="text" placeholder="Buscar rol..." class="kt-input px-3 py-2 border rounded-md text-sm sm:w-64" data-kt-datatable-search="#kt_datatable_roles"/>
            
            <!-- Botón Crear -->
            {{-- Usamos la sintaxis explícita de IF para evitar confusiones de caché --}}
            @if(auth()->user()->can('roles.create'))
                   <div class="flex items-center gap-2.5">
                        <a class="kt-btn kt-btn-primary" href="{{ route('admin.roles.create') }}">
                        + Nuevo Rol
                        </a>
                    </div>
            @endif
        </div>
    </div>
    
    <div
      id="kt_datatable_roles"
      class="kt-card-table"
      data-kt-datatable-page-size="10"
      data-kt-datatable-state-save="false">
      <div class="kt-table-wrapper kt-scrollable overflow-auto">
        <table class="kt-table w-full text-left border-collapse" data-kt-datatable-table="true">
          <thead class="bg-gray-50 text-gray-500 font-semibold">
            <tr>
              <th scope="col" class="p-4 min-w-[200px]" data-kt-datatable-column="name">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">Rol</span>
                    <span class="kt-table-col-sort"></span>
                </span>
              </th>
              
              <th scope="col" class="p-4" data-kt-datatable-column="users">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">Usuarios</span>
                    <span class="kt-table-col-sort"></span>
                </span>
              </th>

              <th scope="col" class="p-4" data-kt-datatable-column="description">
                <span class="kt-table-col flex items-center gap-2">
                    <span class="kt-table-col-label">Descripción</span>
                </span>
              </th>

              <th scope="col" class="p-4 w-32" data-kt-datatable-column="date">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">Creado</span>
                    <span class="kt-table-col-sort"></span>
                </span>
              </th>

              <th scope="col" class="p-4 w-32 text-end" data-kt-datatable-column="actions">
                <span class="kt-table-col">
                    <span class="kt-table-col-label">Acciones</span>
                </span>
              </th>
            </tr>
          </thead>
          <tbody class="text-gray-600"></tbody>
        </table>
      </div>

      <!-- PAGINACIÓN -->
      <div class="kt-datatable-toolbar flex justify-between items-center p-4 border-t border-gray-200">
        <div class="kt-datatable-length flex items-center text-sm text-gray-500">
          Mostrar
          <select class="kt-select kt-select-sm w-16 mx-2 border rounded p-1"
            name="perpage"
            data-kt-datatable-size="true"></select>
          por página
        </div>
        <div class="kt-datatable-info flex items-center gap-4">
          <span data-kt-datatable-info="true" class="text-sm text-gray-500"></span>
          <div class="kt-datatable-pagination flex gap-1"
            data-kt-datatable-pagination="true"></div>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
    'use strict';

var KTRolesTable = (function () {
	var isInitialized = false;
	var instance = null;

	var init = function () {
		if (typeof window.KTDataTable === 'undefined') {
			setTimeout(init, 100);
			return null;
		}
		var KTDataTable = window.KTDataTable;

		if (isInitialized && instance) return instance;

		var datatableEl = document.getElementById('kt_datatable_roles');
		if (!datatableEl) return null;

		var datatable = new KTDataTable(datatableEl, {
			apiEndpoint: '{{ route("admin.roles.data") }}',
			requestMethod: 'GET',
            search: { delay: 400 },
			mapResponse: function (response) { return response; },

			columns: {
				name: {
					title: 'Rol',
                    render: function (value, row) {
                        var badge = row.is_admin 
                            ? '<span class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-purple-100 text-purple-800">Sistema</span>' 
                            : '';
                        return `<span class="font-bold text-gray-800">${value}</span>${badge}`;
                    }
				},
				users: {
					title: 'Usuarios',
                    render: function(value) {
                        return `<div class="flex items-center gap-1">
                                    <span class="text-gray-600 font-bold">${value}</span>
                                    <span class="text-gray-400 text-xs">asignados</span>
                                </div>`;
                    }
				},
				description: {
					title: 'Descripción',
                    render: function (value) {
						return `<span class="text-gray-500 text-sm">${value}</span>`;
					},
				},
				date: {
					title: 'Creado',
				},
                // --- CORRECCIÓN AQUÍ ---
actions: {
                    title: 'Acciones',
                    render: function(value, row) {
                        // Si es Super Admin, texto protegido
                        if (row.is_admin) {
                            return '<span class="text-gray-400 text-xs italic bg-gray-100 px-2 py-1 rounded">Protegido</span>';
                        }

                        // URLs
                        var baseEditUrl = "{{ route('admin.roles.edit', 0) }}"; 
                        var baseDeleteUrl = "{{ route('admin.roles.destroy', 0) }}";
                        var editUrl = baseEditUrl.replace('/0', '/' + row.id);
                        var deleteUrl = baseDeleteUrl.replace('/0', '/' + row.id);
                        var csrfToken = '{{ csrf_token() }}';

                        // Botones con SVG (Inmunes a falta de fuentes)
                        return `
                            <div class="flex justify-end items-center gap-2">
                                <!-- Botón Editar -->
                                <a href="${editUrl}" class="group p-2 rounded-md hover:bg-blue-50 transition">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </a>
                                
                                <!-- Botón Eliminar -->
                                <form action="${deleteUrl}" method="POST" onsubmit="return confirm('¿Estás seguro de eliminar este rol?');" class="inline-block m-0">
                                    <input type="hidden" name="_token" value="${csrfToken}">
                                    <input type="hidden" name="_method" value="DELETE">
                                    <button type="submit" class="group p-2 rounded-md hover:bg-red-50 transition" title="Eliminar">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        `;
                    }
                }
			},
			pageSize: 10,
		});

		isInitialized = true;
		instance = datatable;
		return instance;
	};

	return { init: function () { return init(); } };
})();

function safeInitializeRoles() {
	var element = document.getElementById('kt_datatable_roles');
	if (!element) return;
	KTRolesTable.init();
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', safeInitializeRoles, { once: true });
} else {
	setTimeout(safeInitializeRoles, 1);
}
</script>
@endsection