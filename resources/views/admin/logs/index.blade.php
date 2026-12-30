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
            data-adaptive-table="true"
            id="kt_datatable_logs"
          >
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[300px]" data-kt-datatable-column="user" data-adaptive-mobile="principal" data-adaptive-title="Usuario">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Usuario
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="ip_info" data-adaptive-mobile="detalle" data-adaptive-title="IP / Agente">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 IP / Agente
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="status" data-adaptive-mobile="subtitulo" data-adaptive-title="Evento">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Evento
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="message" data-adaptive-mobile="detalle" data-adaptive-title="Mensaje">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Mensaje
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="date" data-adaptive-mobile="subtitulo" data-adaptive-title="Fecha">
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
{{-- CONFIGURACIÓN Y SCRIPTS --}}
<div id="logs-config" 
    data-api-url="{{ route('admin.logs.data') }}"
    data-minio-url="{{ config('filesystems.disks.s3.url') }}"
>
</div>

@push('scripts')
    @vite('resources/js/admin/logs.js')
@endpush
@endsection