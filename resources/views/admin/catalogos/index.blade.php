@extends('layouts.backend.base')

@section('content')

    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                @if($parent)
                <div class="flex items-center gap-2.5">
                <a href="{{ route('admin.catalogos.index', ['parent_id' => $parent->catalogo_id]) }}" type="button" class="kt-btn kt-btn-icon" title="Subir nivel">
                        <i class="ki-filled ki-double-left"></i>
                </a>
                 <div class="flex flex-col">
                  <a class="text-sm font-medium text-mono hover:text-primary mb-px" href="#">
                   <h1 class="text-xl font-medium leading-none text-mono">
                        {{ $parent->etiqueta }}
                    </h1>
                  </a>
                  <div class="text-sm text-secondary-foreground font-normal hover:text-primary" href="#">
                   {{ $parent->catalogo }}
                  </div>
                 </div>
               </div>
                @else
                <h1 class="text-xl font-medium leading-none text-mono">
                    Catálogos del Sistema
                </h1>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                @can('catalogos.cache')
                    <form action="{{ route('admin.catalogos.cache.clear') }}" method="POST">
                        @csrf

                        <button type="submit" type="button" class="kt-btn kt-btn-destructive" title="Limpiar Caché de Redis">
                            <i class="ki-filled ki-information"></i>
                            Limpiar Caché
                        </button>
                    </form>
                @endcan

                @can('catalogos.create')
                    <button class="kt-btn kt-btn-primary" onclick="openModal()">
                        <i class="ki-filled ki-plus-circle"></i>
                        Nuevo Registro
                    </button>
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
          Catálogos registrados:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">
           <label class="kt-input">
            <i class="ki-filled ki-magnifier">
            </i>
            <input data-kt-datatable-search="#kt_datatable_catalogos" placeholder="Buscar..." type="text" value=""/>
           </label>
          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_catalogos">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="p-4 w-16 text-center" data-kt-datatable-column="orden" data-adaptive-mobile="detalle" data-adaptive-title="Ord.">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Ord.
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 min-w-[200px]" data-kt-datatable-column="etiqueta" data-adaptive-mobile="principal" data-adaptive-title="Etiqueta">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Etiqueta (Nombre)
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="catalogo" data-adaptive-mobile="subtitulo" data-adaptive-title="Clave Interna">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Clave Interna
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="valor" data-adaptive-mobile="detalle" data-adaptive-title="Valor">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Valor
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="activo" data-adaptive-mobile="detalle" data-adaptive-title="Estado">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Estado
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="actions" data-adaptive-mobile="acciones" data-adaptive-title="Acciones">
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

     <!-- Modales -->
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_catalogo">
      <div class="kt-modal-content max-w-[500px] w-full">
       <form id="form_catalogo" method="POST" action="{{ route('admin.catalogos.store') }}">
        @csrf
        <input type="hidden" name="_method" id="form_method" value="POST">
        <input type="hidden" name="parent_id" value="{{ $parent ? $parent->id : '' }}">

        <div class="kt-modal-header">
         <h3 class="kt-modal-title" id="modal_title">Nuevo Catálogo</h3>
         <button type="button" class="kt-modal-close" aria-label="Close modal" data-kt-modal-dismiss="#modal_catalogo">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-x" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
         </button>
        </div>

        <div class="kt-modal-body flex flex-col gap-4">
         <div>
          <label class="kt-form-label mb-1" for="input_etiqueta">Etiqueta *</label>
          <input type="text" name="etiqueta" id="input_etiqueta" class="kt-input w-full" value="" required="">
         </div>

         <div>
          <label class="kt-form-label mb-1" for="input_catalogo">Clave Interna (Slug)</label>
          <input type="text" name="catalogo" id="input_catalogo" class="kt-input w-full">
          <p class="text-xs text-gray-500 mt-1">Identificador único para usar en el código.</p>
         </div>

         <div>
          <label class="kt-form-label mb-1" for="input_valor">Valor Extra *</label>
          <input type="text" name="valor" id="input_valor" class="kt-input w-full" value="" required="">
          <datalist id="modules_list">
           <option value="Seguridad"></option>
           <option value="Auditoría"></option>
           <option value="Roles y Permisos"></option>
           <option value="Gestión de Usuarios"></option>
           <option value="Sistema y Configuración"></option>
          </datalist>
         </div>

         <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
          <div>
           <label class="kt-form-label mb-1" for="input_orden">Orden</label>
           <input type="number" name="orden" id="input_orden" class="kt-input w-full">
          </div>
          <div class="flex items-center h-10">
           <label class="kt-label">
            <input type="checkbox" name="activo" id="input_activo" class="kt-switch kt-switch-sm" value="1">
            Registro Activo
           </label>
          </div>
         </div>
        </div>

        <div class="kt-modal-footer gap-2.5 justify-end">
         <button type="button" class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="#modal_catalogo">
          Cancelar
         </button>
         <button type="submit" class="kt-btn kt-btn-primary">
          Guardar
         </button>
        </div>
       </form>
      </div>
     </div>
     <!-- End of Modales -->

    <!-- FORMULARIO OCULTO GENÉRICO PARA ELIMINAR -->
    <form id="delete_form_generic" action="" method="POST" style="display: none;">
        @csrf
        @method('DELETE')
    </form>

    <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_delete_confirm">
        <div class="kt-modal-content max-w-[500px] w-full">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">Confirmar eliminación</h3>
            <button type="button" class="kt-modal-close" aria-label="Close modal" data-kt-modal-dismiss="#modal">
                <i class="ki-filled ki-cross"></i>
            </button>
        </div>
        <div class="kt-modal-body">
            <div class="rounded-lg bg-muted w-full grow h-[200px]">


                <div class="kt-card p-5 lg:p-7.5 lg:pt-7">
                    <div class="flex flex-col gap-4">
                        <div class="flex items-center justify-between gap-2">
                        <svg class="h-6 w-6 text-red-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <div class="kt-menu" data-kt-menu="true">
                        </div>
                        </div>
                        <div class="flex flex-col gap-3">
                        <a class="text-base font-medium leading-none text-mono hover:text-primary" href="#">
                        ¿Eliminar registro?
                        </a>
                        <span class="text-sm text-secondary-foreground leading-5">
                        ¿Estás seguro de que deseas eliminar este registro? Esta acción no se puede deshacer y podría afectar datos relacionados.
                        </span>
                        </div>
                    </div>
                </div>


            </div>
        </div>
        <div class="kt-modal-footer">
            <div></div>
            <div class="flex gap-4">
            <button class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="#modal_delete_confirm">
                Cancel
            </button>
            <button class="kt-btn" onclick="submitDelete()">
                Eliminar
            </button>
            </div>
        </div>
        </div>
    </div>


{{-- 
    =================================================================
    PUENTE DE DATOS Y CARGA DE JS MODULAR
    =================================================================
--}}

<!-- Pasamos la ruta de Laravel al JS mediante data-attributes -->
<div id="catalogos-config"
     data-api-url="{{ route('admin.catalogos.data') }}"
     data-index-url="{{ route('admin.catalogos.index') }}"
     data-parent-id="{{ $parent ? $parent->id : '' }}"
     data-destroy-url="{{ route('admin.catalogos.destroy', 0) }}"
     data-store-url="{{ route('admin.catalogos.store') }}"
     data-update-url="{{ route('admin.catalogos.update', 0) }}" 
></div>
<!-- Cargamos el JS compilado -->
@push('scripts')
    @vite('resources/js/admin/catalogos.js')
@endpush
@endsection