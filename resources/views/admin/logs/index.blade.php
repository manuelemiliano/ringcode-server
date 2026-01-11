@extends('layouts.backend.base')

@section('content')
<div class="grid w-full space-y-5">
  <div class="kt-card">
    <div class="kt-card-header min-h-16 border-b border-gray-200 py-4 px-6 flex items-center justify-between">
        <h3 class="font-bold text-gray-800">Bitácora de Accesos</h3>
        <!-- Input de Búsqueda -->
        <input type="text" placeholder="Buscar usuario, IP..." class="kt-input px-3 py-2 border rounded-md text-sm sm:w-64" data-kt-datatable-search="#kt_datatable_remote_source"/>
    </div>
    
    <div
      id="kt_datatable_remote_source"
      class="kt-card-table"
      data-kt-datatable-page-size="10"
      data-kt-datatable-state-save="false"
    >
      <div class="kt-table-wrapper kt-scrollable overflow-auto">
        <table class="kt-table w-full text-left border-collapse" data-kt-datatable-table="true">
          <thead class="bg-gray-50 text-gray-500 font-semibold">
            <tr>
              <!-- COLUMNA 1: USUARIO -->
              <th scope="col" class="p-4" data-kt-datatable-column="user">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">Usuario</span>
                    <span class="kt-table-col-sort"></span>
                </span>
              </th>
              
              <!-- COLUMNA 2: IP -->
              <th scope="col" class="p-4" data-kt-datatable-column="ip_info">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">IP / Agente</span>
                    <span class="kt-table-col-sort"></span>
                </span>
              </th>

              <!-- COLUMNA 3: ESTADO -->
              <th scope="col" class="p-4 w-32" data-kt-datatable-column="status">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">Evento</span>
                    <span class="kt-table-col-sort"></span>
                </span>
              </th>

              <!-- COLUMNA 4: MENSAJE -->
              <th scope="col" class="p-4" data-kt-datatable-column="message">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">Mensaje</span>
                    <span class="kt-table-col-sort"></span>
                </span>
              </th>

              <!-- COLUMNA 5: FECHA -->
              <th scope="col" class="p-4 w-40" data-kt-datatable-column="date">
                <span class="kt-table-col cursor-pointer flex items-center gap-2">
                    <span class="kt-table-col-label">Fecha</span>
                    <span class="kt-table-col-sort"></span>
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

var KTDatatableRemoteDataDemo = (function () {
	var isInitialized = false;
	var instance = null;

	var init = function () {
		if (typeof window.KTDataTable === 'undefined') {
			setTimeout(init, 100);
			return null;
		}
		var KTDataTable = window.KTDataTable;

		if (isInitialized && instance) return instance;

		var datatableEl = document.getElementById('kt_datatable_remote_source');
		if (!datatableEl) return null;

        // Limpieza previa (si aplica)
		if (datatableEl.hasAttribute('data-kt-datatable-initialized')) {
            // Lógica de limpieza...
		}

		// --- CONFIGURACIÓN PRINCIPAL ---
		var datatable = new KTDataTable(datatableEl, {
            // URL DE LARAVEL
			apiEndpoint: '{{ route("admin.logs.data") }}',
			requestMethod: 'GET',
            
            // Configurar debounce para el buscador (evitar muchas peticiones)
            search: {
                delay: 400, 
            },

			mapResponse: function (response) {
				// Mapeo directo porque nuestro controlador ya devuelve la estructura correcta
                return response;
			},

            // --- RENDERIZADO DE COLUMNAS ---
			columns: {
				user: {
					title: 'Usuario',
                    // Renderizar Avatar + Nombre + Correo
                    render: function (value, row) {
                        // Colores aleatorios para el avatar si no hay foto
                        var stateClass = row.user.is_guest ? 'bg-gray-100 text-gray-600' : 'bg-blue-50 text-blue-600';
                        
                        return `
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm ${stateClass}">
                                    ${row.user.avatar}
                                </div>
                                <div class="flex flex-col">
                                    <span class="text-gray-800 font-semibold text-sm hover:text-blue-600 cursor-pointer">
                                        ${row.user.name}
                                    </span>
                                    <span class="text-gray-400 text-xs">${row.user.email}</span>
                                </div>
                            </div>
                        `;
                    }
				},
				ip_info: {
					title: 'IP Info',
                    render: function(value, row) {
                        return `
                            <div class="flex flex-col">
                                <span class="text-gray-800 font-medium text-sm">${row.ip_info.ip}</span>
                                <span class="text-gray-400 text-xs" title="${row.user_agent}">${row.ip_info.agent}</span>
                            </div>
                        `;
                    }
				},
				status: {
					title: 'Estado',
					render: function (value, row) {
                        // Badges de Tailwind
                        var badgeClass = row.status === 'success' 
                            ? 'bg-green-100 text-green-700 border-green-200' 
                            : 'bg-red-100 text-red-700 border-red-200';
                        
						return `
							<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ${badgeClass}">
								${row.status_label}
							</span>
						`;
					},
				},
				message: {
                    title: 'Mensaje',
					render: function (value) {
						return `<span class="text-gray-600 text-sm">${value || '-'}</span>`;
					},
				},
				date: {
					title: 'Fecha',
                    render: function(value, row) {
                        return `
                            <div class="flex flex-col">
                                <span class="text-gray-800 text-sm">${row.date}</span>
                                <span class="text-gray-400 text-xs">${row.date_human}</span>
                            </div>
                        `;
                    }
				},
			},
			
            // Configuración
			pageSize: 10,
			stateSave: false, // Desactivar stateSave en dev para evitar cacheo raro
		});

		isInitialized = true;
		instance = datatable;
		return instance;
	};

	return {
		init: function () {
			return init();
		},
	};
})();

// Inicialización segura
function safeInitialize() {
	var element = document.getElementById('kt_datatable_remote_source');
	if (!element) return;
	KTDatatableRemoteDataDemo.init();
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', safeInitialize, { once: true });
} else {
	setTimeout(safeInitialize, 1);
}
</script>
@endsection