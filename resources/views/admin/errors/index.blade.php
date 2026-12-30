@extends('layouts.backend.base')

@section('content')

    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">

                <div class="flex items-center gap-2.5">
                 <div class="flex flex-col">
                  <div class="text-sm text-secondary-foreground font-normal hover:text-primary" href="#">
                   <h1 class="text-xl font-medium leading-none text-mono">
                        Monitor de Errores del Sistema
                    </h1>
                  </div>
                  <div class="text-sm text-secondary-foreground font-normal hover:text-primary" href="#">
                        Log de errores
                  </div>
                 </div>
               </div>
            </div>

            <div class="flex items-center gap-2.5"></div>
        </div>
    </div>

     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="grid gap-5 lg:gap-7.5">
       <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex-wrap gap-2">
         <h3 class="kt-card-title text-sm">
          Registro de errores:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">

            <label class="kt-input">
                <i class="ki-filled ki-magnifier">
                </i>
                <input 
                    data-kt-datatable-search="#kt_datatable_errors" 
                    placeholder="Buscar..." 
                    type="text" 
                    value=""
                />
            </label>

          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_errors">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="p-4 min-w-[200px]" data-kt-datatable-column="date" data-adaptive-mobile="subtitulo" data-adaptive-title="Fecha">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Fecha
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 min-w-[120px]" data-kt-datatable-column="Nivel" data-adaptive-mobile="subtitulo" data-adaptive-title="Nivel">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Nivel
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 max-w-[100px]" data-kt-datatable-column="Code" data-adaptive-mobile="detalle" data-adaptive-title="Code">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Code
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 max-w-[200px]" data-kt-datatable-column="Mensaje" data-adaptive-mobile="principal" data-adaptive-title="Mensaje">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Mensaje
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 max-w-[100px]" data-kt-datatable-column="Origen / Usuario" data-adaptive-mobile="detalle" data-adaptive-title="Origen / Usuario">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Origen / Usuario
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="Stack Trace" data-adaptive-mobile="detalle" data-adaptive-title="Stack Trace">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Stack Trace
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
<style>
.json_code {
    width: 100%;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    word-break: break-word;
    padding: 15px;
    font-family: 'Consolas', 'Monaco', monospace;
    font-size: 13px;
    background-color: #f9fafb;
    color: #1e293b;
    border-radius: 6px;
    border: 1px solid #dbdfe9;
}
.json_code.json_code--nowrap {
    white-space: pre;
    overflow-wrap: normal;
    word-break: normal;
    overflow-x: auto;
}
</style>
     <!-- Modales -->
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_payload">
      <div class="kt-modal-content max-w-[600px] w-full">
       <div class="kt-modal-header">
        <h3 class="kt-modal-title">Payload JSON / Stack Trace</h3>
        <button type="button" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
        <div class="kt-modal-body max-h-[400px] overflow-y-auto pe-2">
         <pre class="json_code" id="json_content"></pre>
        </div>
       <div class="kt-modal-footer gap-2.5 justify-between">
        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
         <input type="checkbox" id="toggle_line_wrap" class="kt-switch kt-switch-sm" checked>
         <span class="text-xs font-medium text-secondary-foreground">Ajuste de línea</span>
        </label>
        <button type="button" class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="true">
          Cerrar
        </button>
      </div>
      </div>
     </div>
     <!-- End of Modales -->

<!-- CONFIGURACIÓN -->
<div id="errors-config" data-api-url="{{ route('admin.errors.data') }}"></div>

@push('scripts')
    @vite('resources/js/admin/system-errors.js')
@endpush
@endsection 