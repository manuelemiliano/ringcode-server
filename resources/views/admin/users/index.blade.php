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
         Directorio de Usuarios
        </h1>
       </div>
       <div class="flex flex-wrap items-center gap-2.5">
        <!-- Botón Crear -->
        {{-- Usamos la sintaxis explícita de IF para evitar confusiones de caché --}}
        @can('users.create')
        <a class="kt-btn kt-btn-primary" href="{{ route('admin.users.create') }}">
           <i class="ki-filled ki-plus-circle"></i> 
           Nuevo Usuario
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
          Usuarios registrados:
         </h3>
         <div class="flex flex-wrap gap-2 lg:gap-5">
          <div class="flex">
           <label class="kt-input">
            <i class="ki-filled ki-magnifier">
            </i>
            <input data-kt-datatable-search="#kt_datatable_users" placeholder="Buscar ..." type="text"/>
           </label>
          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_users">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[300px]" data-kt-datatable-column="name" data-adaptive-mobile="principal" data-adaptive-title="Usuario">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Usuario
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="roles" data-adaptive-mobile="subtitulo" data-adaptive-title="Roles">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Roles
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="status" data-adaptive-mobile="detalle" data-adaptive-title="Estatus">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Estatus
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="created_at" data-adaptive-mobile="detalle" data-adaptive-title="Alta">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Alta
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="actions" data-adaptive-mobile="acciones" data-adaptive-title="Acciones">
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

    <!-- FORMULARIO OCULTO GENÉRICO PARA ELIMINAR -->
    <form id="delete_form_generic" action="" method="POST" style="display: none;">
        @csrf
        @method('DELETE')
    </form>

    <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_delete_confirm">
        <div class="kt-modal-content" style="max-width: 400px !important;">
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






  <div class="kt-modal" data-kt-modal="true" id="modal_activity_history">
    <div class="kt-modal-content max-w-[400px] top-[50%]" style="width: 400px !important; top: 20% !important;">
      <div class="kt-modal-header">
        <h3 class="kt-modal-title">Historial de actividad</h3>
        <button type="button" class="kt-modal-close" aria-label="Close modal" data-kt-modal-dismiss="#modal_activity_history"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-x" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg></button>
      </div>
      <div class="kt-modal-body  max-h-[200px] pe-2 overflow-y-auto" id="modal_activity_scroll_area">
        <div class="rounded-lg bg-muted grow h-[600px]">

          <div class="kt-card-content pb-7" style="background-color: transparent;">
           <div id="activity_timeline_container" class="flex flex-col gap-5"></div>
           <div id="timeline_sentinel" class="h-4 w-full"></div>
           <div id="timeline_loading" class="hidden text-center py-4">
            <span class="loading loading-spinner loading-md text-primary"></span>
           </div>   
          </div>    

        </div>
      </div>
      <div class="kt-modal-footer gap-2.5 justify-end">
        <button class="kt-btn kt-btn-secondary" data-kt-modal-dismiss="#modal_activity_history">Cerrar</button>
      </div>
    </div>
  </div>


{{-- CONFIGURACIÓN Y SCRIPTS --}}
<div id="users-config" 
     data-api-url="{{ route('admin.users.data') }}"
     data-edit-url="{{ route('admin.users.edit', 0) }}"
     data-destroy-url="{{ route('admin.users.destroy', 0) }}"
     data-storage-url="{{ asset('storage') }}"
     data-minio-url="{{ config('filesystems.disks.s3.url') }}"
></div>

@push('scripts')
    @vite('resources/js/admin/users.js')
@endpush

@endsection