@extends('layouts.backend.base')

@section('content')
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Bitácora de Accesos
        </h1>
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
          Accesos registrados:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">
           <label class="kt-input">
            <i class="ki-filled ki-magnifier">
            </i>
            <input data-kt-datatable-search="#kt_datatable_logs" placeholder="Buscar usuario, IP..." type="text" value=""/>
           </label>
          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div 
            data-kt-datatable="true" 
            data-kt-datatable-state-save="false"  
            id="kt_datatable_logs"
          >
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[300px]" data-kt-datatable-column="user">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Usuario
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="ip_info">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 IP / Agente
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="status">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Evento
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="message">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Mensaje
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="date">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Fecha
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

    var KTLogsTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_logs');
            if (!datatableEl) return;

            // 1. Inicializar Tabla
            var datatable = new KTDataTable(datatableEl, {
                apiEndpoint: '{{ route("admin.logs.data") }}',
                requestMethod: 'GET',
                
                // Configuración manual de búsqueda
                search: {
                    delay: 400,
                    key: 'search' 
                },

                mapResponse: function (response) { return response; },

                columns: {
                    user: {
                        title: 'Usuario',
                        render: function (value, row) {
                            var stateClass = row.user.is_guest ? 'bg-gray-100 text-gray-600' : 'bg-blue-50 text-blue-600';
                            return `
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm ${stateClass}">
                                        ${row.user.avatar}
                                    </div>
                                    <div class="flex flex-col">
                                        <span class="text-gray-800 font-semibold text-sm cursor-pointer">
                                            ${row.user.name}
                                        </span>
                                        <span class="text-gray-400 text-xs">${row.user.email}</span>
                                    </div>
                                </div>`;
                        }
                    },
                    ip_info: {
                        title: 'IP Info',
                        render: function(value, row) {
                            return `<div class="flex flex-col"><span class="text-gray-800 font-medium text-sm">${row.ip_info.ip}</span><span class="text-gray-400 text-xs" title="${row.user_agent}">${row.ip_info.agent}</span></div>`;
                        }
                    },
                    status: {
                        title: 'Estado',
                        render: function (value, row) {
                            var badgeClass = row.status === 'success' ? 'bg-green-100 text-green-700 border-green-200' : 'bg-red-100 text-red-700 border-red-200';
                            return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ${badgeClass}">${row.status_label}</span>`;
                        },
                    },
                    message: {
                        title: 'Mensaje',
                        render: function (value) { return `<span class="text-gray-600 text-sm">${value || '-'}</span>`; },
                    },
                    date: {
                        title: 'Fecha',
                        render: function(value, row) {
                            return `<div class="flex flex-col"><span class="text-gray-800 text-sm">${row.date}</span><span class="text-gray-400 text-xs">${row.date_human}</span></div>`;
                        }
                    },
                },
                pageSize: 10,
            });

            // 2. BUSCADOR MANUAL (Solo Enter)
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_logs"]');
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
        document.addEventListener('DOMContentLoaded', function() { KTLogsTable.init(); });
    } else {
        setTimeout(function() { KTLogsTable.init(); }, 100);
    }
</script>
@endsection