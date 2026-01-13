@extends('layouts.backend.base')

@section('content')

    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">

                <div class="flex items-center gap-2.5">
                 <div class="flex flex-col">
                  <div class="text-sm text-secondary-foreground font-normal hover:text-primary" href="#">
                   <h1 class="text-xl font-medium leading-none text-mono">
                        Auditoría del Sistema
                    </h1>
                  </div>
                  <div class="text-sm text-secondary-foreground font-normal hover:text-primary" href="#">
                        MongoDB
                  </div>
                 </div>
               </div>
            </div>

            <div class="flex items-center gap-2.5">

                <!-- Filtro Usuario (Select2) -->
                <!-- Nota: Necesitas tener inicializado Select2 en tu layout o aquí -->
                 Seleccione al usuario:
                 <select
                    class="kt-select"
                    data-kt-select="true"
                    data-kt-select-placeholder="Filtrar Usuario"
                    id="filter_user"
                    data-control="select2"
                    data-allow-clear="true"
                    data-kt-select-config='{
                        "optionsClass": "kt-scrollable overflow-auto max-h-[250px]"
                    }'
                    >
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
          Registros auditados:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">

            <!--begin::Date Range Input-->
            <div class="kt-input w-64">
                <i class="ki-outline ki-calendar">
                </i>
                <input 
                    class="grow" 
                    data-kt-date-picker="true" 
                    data-kt-date-picker-action-buttons="true" 
                    data-kt-date-picker-display-months-count="2" 
                    data-kt-date-picker-input-mode="true" 
                    data-kt-date-picker-months-to-switch="1" 
                    data-kt-date-picker-position-to-input="left" 
                    data-kt-date-picker-selection-dates-mode="multiple-ranged" 
                    data-kt-date-picker-type="multiple" 
                    id="kt_daterangepicker_1" 
                    placeholder="Seleccione un rango de fechas" 
                    readonly="" 
                    type="text"
                />
            </div>
            <!--end::Date Range Input-->
            &nbsp;&nbsp;&nbsp;
            <label class="kt-input">
                <i class="ki-filled ki-magnifier">
                </i>
                <input 
                    data-kt-datatable-search="#kt_datatable_audit" 
                    placeholder="Buscar..." 
                    type="text" 
                    value=""
                />
            </label>

          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false"  id="kt_datatable_audit">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="p-4 min-w-[200px]" data-kt-datatable-column="date">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Fecha
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 min-w-[120px]" data-kt-datatable-column="usuario">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Usuario
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="permiso">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Acción/Permiso
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 min-w-[300px]" data-kt-datatable-column="details">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Detalles (Método/URL)
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="status">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Status
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="actions">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Payload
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

     <!-- Modales -->
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_payload">
      <div class="kt-modal-content max-w-[500px] w-full">
       <div class="kt-modal-header justify-end border-0 pt-5">
        <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
       <div class="kt-modal-body flex flex-col items-center pt-0 pb-10">
            <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                <h3 class="text-lg leading-6 font-medium text-gray-900 mb-2">Detalle de la Transacción</h3>
                <div class="bg-gray-800 rounded p-4 overflow-auto max-h-96">
                    <pre class="text-green-400 text-xs font-mono" id="json_content"></pre>
                </div>
            </div>
            <div class="flex justify-end">
                <div class="kt-container-fixed">
                    <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
                        <div class="flex flex-col justify-center gap-2">
                        </div>
                        <div class="flex items-center gap-2.5">
                            <a class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">
                                Cerrar
                            </a>
                        </div>
                    </div>
                </div>
            </div>
       </div>
      </div>
     </div>
     <!-- End of Modales -->


<script>
    'use strict';

    var KTAuditTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_audit');
            if (!datatableEl) return;

            // 1. INICIALIZAR TABLA (Una sola vez, configuración simple)
            var datatable = new KTDataTable(datatableEl, {
                apiEndpoint: '{{ route("admin.auditoria.data") }}',
                requestMethod: 'GET',
                search: {
                    delay: 400,
                    key: 'search' // Coincide con el controlador
                },
                mapResponse: function (response) { return response; },
                columns: {
                    date: {
                        title: 'Fecha',
                        render: function(val, row) { return `<div class="flex flex-col"><span class="text-gray-800 font-bold text-sm">${row.date}</span><span class="text-gray-400 text-xs">${row.date_human}</span></div>`; }
                    },
                    usuario: {
                        title: 'Usuario',
                        render: function(val, row) {
                            var color = val === 'Invitado' ? 'text-gray-500' : 'text-blue-600 font-bold';
                            return `<span class="${color}">${val}</span><div class="text-xs text-gray-400" title="${row.ip}">${row.ip}</div>`;
                        }
                    },
                    permiso: { title: 'Acción', render: function(val) { 
                        return `<span class="kt-badge kt-badge-outline">${val}</span>`; 
                        } 
                    },
                    details: {
                        title: 'Detalles',
                        render: function(val, row) {
                            var methodColor = row.metodo === 'GET' ? 'text-blue-500' : (row.metodo === 'POST' ? 'text-green-500' : 'text-orange-500');
                            return `<div class="flex flex-col"><span class="font-mono text-xs ${methodColor} font-bold">${row.metodo}</span><span class="text-gray-600 text-xs truncate w-48" title="${row.full_url}">${row.url}</span></div>`;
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
                            var safeJson = encodeURIComponent(row.payload_json);
                            return `<div class="flex justify-end"><button class="btn btn-icon btn-sm btn-light-info" onclick="showPayload('${safeJson}')" title="Ver Datos"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" /></svg></button></div>`;
                        }
                    }
                },
                pageSize: 10,
            });

            // 2. CONECTAR SELECT DE USUARIO AL BUSCADOR
            const filterUserSelect = document.getElementById('filter_user');
            if (filterUserSelect) {
                filterUserSelect.addEventListener('change', function() {
                    const userId = this.value;
                    if (userId) {
                        // AQUÍ ESTÁ EL TRUCO: Enviamos el prefijo 'uid:'
                        console.log('Filtrando por usuario:', userId);
                        datatable.search('uid:' + userId);
                        
                        // Opcional: Limpiar el input de texto visualmente para no confundir
                        if(searchInput) searchInput.value = ''; 
                    } else {
                        // Si borran la selección, limpiamos la búsqueda
                        datatable.search('');
                    }
                });
            }

            // 3. BUSCADOR DE TEXTO (Enter)
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_audit"]');
            if (searchInput) {
                searchInput.addEventListener('keyup', function (e) {
                    if (e.key === 'Enter') {
                        // Limpiamos el select si escriben manualmente
                        if(filterUserSelect) filterUserSelect.value = '';
                        datatable.search(e.target.value);
                    }
                });
            }

            // 4. CARGA INICIAL (Si venimos desde la tabla de usuarios)
            // Esto sucede automáticamente solo una vez al cargar la página
            const urlParams = new URLSearchParams(window.location.search);
            const initialUserId = urlParams.get('user_id');
            
            if (initialUserId) {
                // Ejecutamos la búsqueda inmediatamente
                // Nota: El select ya viene seleccionado desde Blade, así que solo disparamos la búsqueda
                datatable.search('uid:' + initialUserId);
            }
        };

        return { init: function () { init(); } };
    })();

    // Modal
    function showPayload(encodedJson) {
        var json = decodeURIComponent(encodedJson);
        document.getElementById('json_content').textContent = json;
        const modalPayload = document.getElementById('modal_payload');
		const modal = KTModal.getInstance(modalPayload);
		modal?.show();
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