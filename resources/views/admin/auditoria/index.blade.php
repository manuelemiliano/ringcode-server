@extends('layouts.backend.base')

@section('content')
<div class="grid w-full space-y-5">
  
  <div class="kt-card">
    <div class="kt-card-header min-h-16 border-b border-gray-200 py-4 px-6 flex flex-col md:flex-row items-center justify-between gap-4">
        <h3 class="font-bold text-gray-800 text-lg">Auditoría del Sistema (MongoDB)</h3>
        
        <!-- BARRA DE HERRAMIENTAS / FILTROS -->
        <div class="flex flex-wrap gap-3 items-center w-full md:w-auto">
            
            <!-- Filtro Usuario (Select2) -->
            <!-- Nota: Necesitas tener inicializado Select2 en tu layout o aquí -->
            <select id="filter_user" class="form-select w-48" data-control="select2" data-placeholder="Filtrar Usuario" data-allow-clear="true">
                <option></option>
                @if($preselectedUser)
                    <option value="{{ $preselectedUser->id }}" selected>{{ $preselectedUser->usuario }}</option>
                @endif
                <!-- Aquí idealmente cargarías usuarios vía AJAX si son muchos, o todos si son pocos -->
                @foreach(\App\Models\Usuario::limit(50)->get() as $u)
                    @if(!$preselectedUser || $u->id != $preselectedUser->id)
                        <option value="{{ $u->id }}">{{ $u->usuario }}</option>
                    @endif
                @endforeach
            </select>

            <!-- Filtro Fechas -->
            <input class="kt-input px-3 py-2 border rounded-md text-sm w-56" placeholder="Rango de Fechas" id="kt_daterangepicker_1" />

            <!-- Buscador General -->
            <input type="text" placeholder="Buscar..." class="kt-input px-3 py-2 border rounded-md text-sm w-48" data-kt-datatable-search="#kt_datatable_audit"/>
        </div>
    </div>
    
    <div id="kt_datatable_audit" class="kt-card-table" data-kt-datatable-page-size="10">
      <div class="kt-table-wrapper kt-scrollable overflow-auto">
        <table class="kt-table w-full text-left border-collapse" data-kt-datatable-table="true">
          <thead class="bg-gray-50 text-gray-500 font-semibold">
            <tr>
              <th scope="col" class="p-4" data-kt-datatable-column="date">Fecha</th>
              <th scope="col" class="p-4" data-kt-datatable-column="usuario">Usuario</th>
              <th scope="col" class="p-4" data-kt-datatable-column="permiso">Acción/Permiso</th>
              <th scope="col" class="p-4" data-kt-datatable-column="details">Detalles (Método/URL)</th>
              <th scope="col" class="p-4 text-center" data-kt-datatable-column="status">Status</th>
              <th scope="col" class="p-4 text-end" data-kt-datatable-column="actions">Payload</th>
            </tr>
          </thead>
          <tbody class="text-gray-600"></tbody>
        </table>
      </div>
      <!-- Paginación Estándar -->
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

<!-- MODAL VER PAYLOAD -->
<div id="modal_payload" class="fixed inset-0 z-50 hidden" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeModal()"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-3xl w-full">
            <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                <h3 class="text-lg leading-6 font-medium text-gray-900 mb-2">Detalle de la Transacción</h3>
                <div class="bg-gray-800 rounded p-4 overflow-auto max-h-96">
                    <pre class="text-green-400 text-xs font-mono" id="json_content"></pre>
                </div>
            </div>
            <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                <button type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" onclick="closeModal()">
                    Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    'use strict';

    var KTAuditTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_audit');
            if (!datatableEl) return;

            var datatable = new KTDataTable(datatableEl, {
                apiEndpoint: '{{ route("admin.auditoria.data") }}',
                requestMethod: 'GET',
                search: { delay: 400, key: 'search' },
                mapResponse: function (response) { return response; },
                columns: {
                    date: { // <--- Esta llave debe coincidir con el JSON 'date'
                        title: 'Fecha',
                        render: function(val, row) {
                            return `<div class="flex flex-col">
                                        <span class="text-gray-800 font-bold text-sm">${row.date}</span>
                                        <span class="text-gray-400 text-xs">${row.date_human}</span>
                                    </div>`;
                        }
                    },
                    usuario: {
                        title: 'Usuario',
                        render: function(val, row) {
                            // Badge distinto si es Invitado
                            var color = val === 'Invitado' ? 'text-gray-500' : 'text-blue-600 font-bold';
                            return `<span class="${color}">${val}</span>
                                    <div class="text-xs text-gray-400" title="${row.ip}">${row.ip}</div>`;
                        }
                    },
                    permiso: {
                        title: 'Acción',
                        render: function(val) {
                            return `<code class="bg-gray-100 text-gray-700 px-2 py-1 rounded text-xs border">${val}</code>`;
                        }
                    },
                    details: {
                        title: 'Detalles',
                        render: function(val, row) {
                            var methodColor = row.metodo === 'GET' ? 'text-blue-500' : (row.metodo === 'POST' ? 'text-green-500' : 'text-orange-500');
                            return `<div class="flex flex-col">
                                        <span class="font-mono text-xs ${methodColor} font-bold">${row.metodo}</span>
                                        <span class="text-gray-600 text-xs truncate w-48" title="${row.full_url}">${row.url}</span>
                                    </div>`;
                        }
                    },
                    status: {
                        title: 'Status',
                        render: function(val) {
                            var color = val >= 200 && val < 300 ? 'bg-green-100 text-green-800' : (val >= 300 && val < 400 ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800');
                            return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${color}">${val}</span>`;
                        }
                    },
                    actions: {
                        title: 'Payload',
                        render: function(val, row) {
                            // Botón para ver JSON
                            // Codificamos el JSON para pasarlo sin errores
                            var safeJson = encodeURIComponent(row.payload_json);
                            return `
                                <div class="flex justify-end">
                                    <button class="btn btn-icon btn-sm btn-light-info" onclick="showPayload('${safeJson}')" title="Ver Datos">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" /></svg>
                                    </button>
                                </div>`;
                        }
                    }
                },
                pageSize: 10,
            });

            // --- FILTROS EXTERNOS ---
            
            // 1. Buscador Enter
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_audit"]');
            if (searchInput) {
                searchInput.addEventListener('keyup', function (e) {
                    if (e.key === 'Enter') datatable.search(e.target.value);
                });
            }

            // 2. Filtro Usuario (Select2)
            $('#filter_user').on('change', function() {
                var userId = $(this).val();
                // Enviamos ?user_id=123 a la API
                // KTDataTable permite agregar queryParams extras?
                // La forma más fácil es reconstruir la URL
                var newUrl = '{{ route("admin.auditoria.data") }}' + '?user_id=' + userId;
                // Si ya hay rango de fechas, lo mantenemos (lógica simple aquí, idealmente usar una función de buildUrl)
                var dates = $('#kt_daterangepicker_1').val();
                if(dates) newUrl += '&date_range=' + dates;

                datatable.setApiEndpoint(newUrl); // Metodo hipotetico, si no existe en tu version de KTUI, se reinicializa
                // En KTUI v9 a veces es mejor simplemente reload() si soporta query params dinamicos.
                // Truco robusto: Destruir y reinit o usar metodo de la libreria si existe.
                // Como KTUI data table es simple, modificamos options.apiEndpoint y llamamos load()
                datatable.options.apiEndpoint = newUrl;
                datatable.reload();
            });

            // 3. Filtro Fechas (Flatpickr)
            $("#kt_daterangepicker_1").flatpickr({
                mode: "range",
                dateFormat: "Y-m-d",
                onChange: function(selectedDates, dateStr, instance) {
                    if (selectedDates.length === 2) {
                        var userId = $('#filter_user').val();
                        var newUrl = '{{ route("admin.auditoria.data") }}' + '?date_range=' + dateStr;
                        if(userId) newUrl += '&user_id=' + userId;
                        
                        datatable.options.apiEndpoint = newUrl;
                        datatable.reload();
                    }
                }
            });
        };
        return { init: function () { init(); } };
    })();

    // Lógica del Modal JSON
    function showPayload(encodedJson) {
        var json = decodeURIComponent(encodedJson);
        document.getElementById('json_content').textContent = json;
        document.getElementById('modal_payload').classList.remove('hidden');
    }

    function closeModal() {
        document.getElementById('modal_payload').classList.add('hidden');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { KTAuditTable.init(); });
    } else {
        setTimeout(function() { KTAuditTable.init(); }, 100);
    }
</script>
@endsection