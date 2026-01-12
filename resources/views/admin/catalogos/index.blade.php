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
            <div class="flex items-center gap-2.5">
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
         <div data-kt-datatable="true" data-kt-datatable-state-save="false"  id="kt_datatable_catalogos">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="p-4 w-16 text-center" data-kt-datatable-column="orden">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Ord.
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4 min-w-[200px]" data-kt-datatable-column="etiqueta">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Etiqueta (Nombre)
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="catalogo">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Clave Interna
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="valor">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Valor
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="activo">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Estado
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="p-4" data-kt-datatable-column="actions">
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
       <div class="kt-modal-header justify-end border-0 pt-5">
        <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
       <div class="kt-modal-body flex flex-col items-center pt-0 pb-10">
            <form id="form_catalogo" method="POST" action="{{ route('admin.catalogos.store') }}">
                @csrf
                <input type="hidden" name="_method" id="form_method" value="POST">
                <input type="hidden" name="parent_id" value="{{ $parent ? $parent->id : '' }}">
                <div class="col-span-6">
                    <div class="flex flex-col gap-5 lg:gap-7.5">
                        <div class="kt-card min-w-full">
                            <div class="kt-card-header gap-2">
                            <h3 class="kt-card-title" id="modal_title">
                            Nuevo Permiso
                            </h3>
                            <div class="flex items-center gap-2">
                            <label class="kt-label">
                                <input type="checkbox" name="activo" id="input_activo" class="kt-switch kt-switch-sm" value="1">
                                Registro Activo
                            </label>
                            </div>
                            </div>
                            <div class="kt-card-content lg:py-7.5 py-5">
                            <div class="kt-card-content grid gap-5">
                                <div class="w-full">
                                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                                        Etiqueta
                                        </label>
                                        <div class="flex flex-col tems-start grow gap-3 w-full">
                                        <input type="text" name="etiqueta" id="input_etiqueta" class="kt-input" value="" required="">
                                        </div>
                                    </div>
                                </div>

                                <div class="w-full">
                                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                                        Clave Interna (Slug)
                                        </label>
                                        <div class="flex flex-col tems-start grow gap-3 w-full">
                                        <input type="text" name="catalogo" id="input_catalogo" class="kt-input">
                                        <p class="text-xs text-gray-500 mt-1">Identificador único para usar en el código.</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="w-full">
                                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                                        Valor Extra
                                        </label>
                                        <div class="flex flex-col tems-start grow gap-3 w-full">
                                        <input type="text" name="valor" id="input_valor" class="kt-input" value="" required="">
                                        <datalist id="modules_list">
                                            <option value="Seguridad"></option>
                                            <option value="Auditoría"></option>
                                            <option value="Roles y Permisos"></option>
                                            <option value="Gestión de Usuarios"></option>
                                            <option value="Sistema y Configuración"></option>
                                        </datalist>
                                        </div>
                                    </div>
                                </div>

                                <div class="w-full">
                                    <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
                                        <label class="kt-form-label flex items-center gap-1 max-w-56">
                                        Orden
                                        </label>
                                        <div class="flex flex-col tems-start grow gap-3 w-full">
                                        <input type="number" name="orden" id="input_orden" class="kt-input">
                                        </div>
                                    </div>
                                </div>


                            </div>
                            <div class="border-t border-border my-7.5">
                            </div>

                            <div class="flex justify-end">
                                <div class="kt-container-fixed">
                                    <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
                                        <div class="flex flex-col justify-center gap-2">
                                        </div>
                                        <div class="flex items-center gap-2.5">
                                            <a class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">
                                                Cancelar
                                            </a>
                                            <button type="submit" class="kt-btn kt-btn-primary">
                                                Guardar
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            </div>
                        </div>
                    </div>
                </div>
            </form>
       </div>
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


<script>
    'use strict';

    // --- VARIABLES GLOBALES PARA EL ID DEL PADRE ---
    var parentId = "{{ $parent ? $parent->id : '' }}";

    var KTCatalogosTable = (function () {
        var init = function () {
            if (typeof window.KTDataTable === 'undefined') return;
            var datatableEl = document.getElementById('kt_datatable_catalogos');
            if (!datatableEl) return;

            var datatable = new KTDataTable(datatableEl, {
                // Enviamos el parent_id en la URL
                apiEndpoint: '{{ route("admin.catalogos.data") }}' + (parentId ? '/' + parentId : ''),
                requestMethod: 'GET',
                search: { delay: 400, key: 'search' },
                mapResponse: function (response) { return response; },
                columns: {
                    orden: { title: 'Ord.', render: function(val) { return `<span class="font-mono text-gray-500">${val}</span>`; } },
                    etiqueta: {
                        title: 'Etiqueta',
                        render: function (value, row) {
                            // Si tiene hijos, mostramos icono de carpeta y link para entrar
                            var icon = row.hijos_count > 0 
                                ? '<span class="text-yellow-500 mr-2"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 inline" viewBox="0 0 20 20" fill="currentColor"><path d="M2 6a2 2 0 012-2h5l2 2h5a2 2 0 012 2v6a2 2 0 01-2 2H4a2 2 0 01-2-2V6z" /></svg></span>'
                                : '<span class="text-gray-300 mr-2"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 inline" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg></span>';
                            
                            // Link para navegar (Drill-down)
                            var url = "{{ route('admin.catalogos.index') }}" + "?parent_id=" + row.id;
                            
                            // Si es carpeta o raíz, es un link. Si es hoja final, texto plano.
                            // Para consistencia, siempre permitimos entrar por si quieren agregar hijos a cualquier nivel.
                            return `<a href="${url}" class="text-gray-800 font-bold hover:text-blue-600 flex items-center">${icon} ${value}</a>`;
                        }
                    },
                    catalogo: { title: 'Clave', render: function(val) { return `<code class="bg-gray-100 text-pink-600 px-2 py-1 rounded text-xs">${val}</code>`; } },
                    valor: { title: 'Valor' },
                    activo: {
                        title: 'Estado',
                        render: function (val) {
                            return val 
                                ? '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Activo</span>'
                                : '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">Inactivo</span>';
                        }
                    },
                    actions: {
                        title: 'Acciones',
                        render: function(value, row) {
                            var rowData = JSON.stringify(row).replace(/"/g, '&quot;');
                            
                            // URL de eliminación
                            var deleteUrl = "{{ route('admin.catalogos.destroy', 0) }}".replace('/0', '/' + row.id);

                            return `
                                <div class="flex justify-end gap-2">
                                    <!-- Botón Editar -->
                                    <button class="btn btn-icon btn-sm btn-light-primary" onclick="editItem(${rowData})">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                    </button>
                                    
                                    <!-- Botón Eliminar (Llamada al Modal) -->
                                    <button class="btn btn-icon btn-sm btn-light-danger" onclick="confirmDelete('${deleteUrl}')">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                    </button>
                                </div>`;
                        }
                    }
                },
                pageSize: 10,
            });

            // Buscador con Enter
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_catalogos"]');
            if (searchInput) {
                searchInput.addEventListener('keyup', function (e) {
                    if (e.key === 'Enter' || e.keyCode === 13) datatable.search(e.target.value);
                });
            }
        };
        return { init: function () { init(); } };
    })();

    // --- LÓGICA DEL MODAL ---

    const modalElement = document.getElementById('modal_catalogo');
    const formElement = document.getElementById('form_catalogo');
    const titleElement = document.getElementById('modal_title');
    const methodInput = document.getElementById('form_method');

    // Inputs del formulario
    const inputEtiqueta = document.getElementById('input_etiqueta');
    const inputCatalogo = document.getElementById('input_catalogo');
    const inputValor = document.getElementById('input_valor');
    const inputOrden = document.getElementById('input_orden');
    const inputActivo = document.getElementById('input_activo');

    function openModal() {
        // 1. Resetear Formulario
        formElement.reset();
        
        // 2. Configurar para CREAR (POST)
        methodInput.value = 'POST';
        formElement.action = "{{ route('admin.catalogos.store') }}";
        titleElement.innerText = parentId ? 'Nueva Opción' : 'Nuevo Catálogo Raíz';
        
        // 3. Valores por defecto
        inputActivo.checked = true;
        // Si estamos dentro de una carpeta, sugerimos el siguiente orden (opcional)
        inputOrden.value = 0; 

        // 4. Mostrar
		const modal = KTModal.getInstance(modalElement);
		modal?.show();
        
        // Focus en el primer campo
        setTimeout(() => inputEtiqueta.focus(), 100);
    }

    function editItem(row) {
        // 1. Llenar Formulario con datos de la fila
        titleElement.innerText = 'Editar: ' + row.etiqueta;
        inputEtiqueta.value = row.etiqueta;
        inputCatalogo.value = row.catalogo;
        inputValor.value = row.valor !== '-' ? row.valor : ''; // Limpiar el guion visual
        inputOrden.value = row.orden;
        inputActivo.checked = row.activo; // row.activo ya viene como booleano desde el controller

        // 2. Configurar para EDITAR (PUT)
        methodInput.value = 'PUT';
        
        // Generar URL de update: /catalogos/{id}
        var updateUrl = "{{ route('admin.catalogos.update', 0) }}".replace('/0', '/' + row.id);
        formElement.action = updateUrl;

        // 3. Mostrar
        modalElement.classList.remove('hidden');
    }

    // --- MEJORA UX: AUTO-GENERAR SLUG ---
    // Al escribir en etiqueta, generamos la clave automáticamente si estamos creando
    inputEtiqueta.addEventListener('input', function() {
        if (methodInput.value === 'POST') { // Solo al crear
            let text = this.value;
            
            // Lógica: Mayúsculas, sin acentos, espacios por guiones bajos
            let slug = text.normalize("NFD").replace(/[\u0300-\u036f]/g, "") // Quitar acentos
                           .toUpperCase()
                           .replace(/[^A-Z0-9\s]/g, '') // Quitar caracteres raros
                           .replace(/\s+/g, '_');       // Espacios a guiones bajos
            
            // Prefijo opcional: Si es hijo 'OPC_', si es padre 'SYS_' (puedes quitar esto si prefieres limpio)
            let prefix = parentId ? 'OPC_' : 'SYS_';
            
            inputCatalogo.value = prefix + slug;
        }
    });

    // --- LÓGICA DE ELIMINACIÓN ---
    
    const deleteModal = document.getElementById('modal_delete_confirm');
    const deleteForm = document.getElementById('delete_form_generic');

    function confirmDelete(url) {
        // 1. Asignar la URL al formulario oculto
        deleteForm.action = url;
        
        // 2. Mostrar el modal
		const modal = KTModal.getInstance(deleteModal);
		modal?.show();
    }

    function submitDelete() {
        // 3. Enviar el formulario
        deleteForm.submit();
    }
    
    // --- FIN LÓGICA DE ELIMINACIÓN --- 

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { KTCatalogosTable.init(); });
    } else {
        setTimeout(function() { KTCatalogosTable.init(); }, 100);
    }
</script>
@endsection