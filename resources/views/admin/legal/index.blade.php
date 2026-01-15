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
         Documentos Legales y Avisos
        </h1>
       </div>
       <div class="flex items-center gap-2.5">
        <!-- Botón Crear -->
        {{-- Usamos la sintaxis explícita de IF para evitar confusiones de caché --}}
        @can('legal.create')
        <a class="kt-btn kt-btn-primary" href="{{ route('admin.legal.create') }}">
           <i class="ki-filled ki-plus-circle"></i> 
           Redactar Documento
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
            <input data-kt-datatable-search="#kt_datatable_legal" placeholder="Buscar documento..." type="text"/>
           </label>
          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false"  id="kt_datatable_legal">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[200px]" data-kt-datatable-column="nombre">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Documento
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="tipo">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Tipo
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="version_actual">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Versión Vigente
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="roles_names">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Audiencia
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="obligatorio">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Requerido
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[70px]" data-kt-datatable-column="actions">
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
    var KTLegalTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_legal');
            if (!datatableEl) return;

            var datatable = new KTDataTable(datatableEl, {
                apiEndpoint: '{{ route("admin.legal.data") }}',
                requestMethod: 'GET',
                search: { delay: 400, key: 'search' },
                mapResponse: function (response) { return response; },
                columns: {
                    nombre: {
                        title: 'Documento',
                        render: function (value, row) {
                            return `
                                <div class="flex flex-col">
                                    <span class="font-bold text-gray-800 hover:text-blue-600 cursor-pointer">${value}</span>
                                    <code class="text-xs text-pink-600 bg-gray-100 px-1 rounded w-fit mt-1">${row.slug}</code>
                                </div>`;
                        }
                    },
                    tipo: { 
                        title: 'Tipo',
                        render: function(val) {
                            return `<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-700">${val}</span>`;
                        }
                    },
                    version_actual: {
                        title: 'Estado / Versión',
                        render: function(val, row) {
                            // CASO 1: No hay nada publicado, solo borrador inicial
                            if (!row.v_publica && row.status_ultimo === 'DOC_BORRADOR') {
                                return `<span class="badge badge-light-warning">Borrador v${row.v_ultima}</span>`;
                            }

                            // CASO 2: Hay publicado y coincide con la última (Todo estable)
                            if (row.v_publica === row.v_ultima && row.status_ultimo === 'DOC_PUBLICADO') {
                                return `<span class="badge badge-light-success">Vigente v${row.v_publica}</span>`;
                            }

                            // CASO 3: Hay publicado PERO hay un borrador más nuevo (El caso que te interesa)
                            if (row.v_publica && row.v_publica !== row.v_ultima) {
                                return `
                                    <div class="flex flex-col gap-1">
                                        <span class="badge badge-light-success">Vigente v${row.v_publica}</span>
                                        <span class="badge badge-light-warning border border-warning dashed text-xs">
                                            <i class="fa fa-pen text-yellow-600 text-xs mr-1"></i> Editando v${row.v_ultima}
                                        </span>
                                    </div>
                                `;
                            }

                            // Fallback (Obsoleto o raro)
                            return `<span class="badge badge-light-secondary">${row.v_ultima}</span>`;
                        }
                    },
                    roles_names: {
                        title: 'Audiencia',
                        render: function(val, row) {
                            // Trucar si es muy largo
                            let text = val.length > 30 ? val.substring(0, 30) + '...' : val;
                            return `<span class="text-gray-600 text-sm" title="${val}">${text} <span class="text-xs text-gray-400">(${row.roles_count})</span></span>`;
                        }
                    },
                    obligatorio: {
                        title: 'Requerido',
                        render: function(val) {
                            return val 
                                ? '<span class="text-red-600 font-bold text-xs">OBLIGATORIO</span>'
                                : '<span class="text-gray-400 text-xs">Opcional</span>';
                        }
                    },
                    actions: {
                        title: 'Acciones',
                        render: function(value, row) {
                            // URL para ver/previsualizar
                            var showUrl = "{{ route('admin.legal.show', 0) }}".replace('/0', '/' + row.id);
                            
                            return `
                                <div class="flex justify-end gap-2">
                                    <!-- Ver Documento -->
                                    <a href="${showUrl}" class="group p-2 rounded-md hover:bg-blue-50 transition" title="Ver / Publicar">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </a>
                                </div>`;
                        }
                    }
                },
                pageSize: 10,
            });

            // Buscador
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_legal"]');
            if (searchInput) {
                searchInput.addEventListener('keyup', function (e) {
                    if (e.key === 'Enter') datatable.search(e.target.value);
                });
            }
        };
        return { init: function () { init(); } };
    })();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { KTLegalTable.init(); });
    } else {
        setTimeout(function() { KTLegalTable.init(); }, 100);
    }
</script>
@endsection