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
       <div class="flex flex-wrap items-center gap-2.5">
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
          Documentos registrados:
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
         <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_legal">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[200px]" data-kt-datatable-column="nombre" data-adaptive-mobile="principal" data-adaptive-title="Documento">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Documento
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="tipo" data-adaptive-mobile="subtitulo" data-adaptive-title="Tipo">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Tipo
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="version_actual" data-adaptive-mobile="detalle" data-adaptive-title="Versión Vigente">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Versión Vigente
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="roles_names" data-adaptive-mobile="detalle" data-adaptive-title="Audiencia">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Audiencia
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[150px]" data-kt-datatable-column="obligatorio" data-adaptive-mobile="detalle" data-adaptive-title="Requerido">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Requerido
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[70px]" data-kt-datatable-column="actions" data-adaptive-mobile="acciones" data-adaptive-title="Acciones">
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
      
{{-- CONFIGURACIÓN Y SCRIPTS --}}
<div id="legal-config" 
     data-api-url="{{ route('admin.legal.data') }}"
     data-show-url="{{ route('admin.legal.show', 0) }}">
</div>

@push('scripts')
    @vite('resources/js/admin/legal.js')
@endpush

@endsection