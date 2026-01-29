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
          Registros auditados:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">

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
                 Permiso
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="nombre">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Acción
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
<style>
.json_code {
    /* 2. La Magia para JSON (IMPORTANTE) */
    width: 100%;
    white-space: pre-wrap;       /* Conserva saltos de línea y espacios, PERO ajusta al ancho */
    overflow-wrap: break-word;   /* Rompe cadenas largas (hashes, tokens, base64) */
    word-wrap: break-word;       /* Compatibilidad extra */
    padding: 15px;
    font-family: 'Consolas', 'Monaco', monospace;
    font-size: 14px;
    background-color: #ffffffff;   /* Fondo oscuro (estilo VS Code) */
    color: #4e4e4eff;              /* Color de string JSON típico */
    border-radius: 6px;
    border: 1px solid #c7c7c7ff;
}
</style>
     <!-- Modales -->
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_payload">
      <div class="kt-modal-content max-w-[500px] w-full">
       <div class="kt-modal-header">
        <h3 class="kt-modal-title">Payload JSON</h3>
        <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
        <div class="kt-modal-body max-h-[200px] pe-2">
        <div class="rounded-lg bg-muted w-full grow h-[600px] json_code" id="json_content">
        </div>
        </div>
       <div class="kt-modal-footer gap-2.5 justify-end">
        <a class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="true">
          Cerrar
        </a>
      </div>
      </div>
     </div>
     <!-- End of Modales -->
{{-- 
    =================================================================
    PUENTE DE DATOS Y CARGA DE JS MODULAR
    =================================================================
--}}

<!-- Pasamos la ruta de Laravel al JS mediante data-attributes -->
<div id="audit-config" 
     class="d-none"
     data-api-url="{{ route('admin.auditoria.data') }}"
></div>

<!-- Cargamos el JS compilado -->
@push('scripts')
    @vite('resources/js/admin/audit.js')
@endpush
@endsection