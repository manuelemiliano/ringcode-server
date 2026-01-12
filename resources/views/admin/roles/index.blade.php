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
         Gestión de roles
        </h1>
       </div>
       <div class="flex items-center gap-2.5">
        <!-- Botón Crear -->
        {{-- Usamos la sintaxis explícita de IF para evitar confusiones de caché --}}
        @if(auth()->user()->can('roles.create'))
        <a class="kt-btn kt-btn-primary" href="{{ route('admin.roles.create') }}">
         + Nuevo Rol
        </a>
        @endif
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
            <input data-kt-datatable-search="#kt_datatable_roles" placeholder="Buscar roles" type="text" value=""/>
           </label>
          </div>
         </div>
        </div>
        <div class="kt-card-content">
         <div data-kt-datatable="true" data-kt-datatable-state-save="false"  id="kt_datatable_roles">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[300px]" data-kt-datatable-column="name">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Rol
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="users">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Usuarios
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="description">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Descripción
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="date">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Creado
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[180px]" data-kt-datatable-column="actions">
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

var KTRolesTable = (function () {
	var init = function () {
		if (typeof window.KTDataTable === 'undefined') return;
		var datatableEl = document.getElementById('kt_datatable_roles');
		if (!datatableEl) return;

		var datatable = new KTDataTable(datatableEl, {
			apiEndpoint: '{{ route("admin.roles.data") }}',
			requestMethod: 'GET',
            // Config manual
            search: {
                delay: 400,
                key: 'search'
            },
			mapResponse: function (response) { return response; },
			columns: {
				name: {
					title: 'Rol',
                    render: function (value, row) {
                        var badge = row.is_admin ? '<span class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-purple-100 text-purple-800">Sistema</span>' : '';
                        return `<span class="font-bold text-gray-800">${value}</span>${badge}`;
                    }
				},
				users: {
					title: 'Usuarios',
                    render: function(value) {
                        return `<div class="flex items-center gap-1"><span class="text-gray-600 font-bold">${value}</span><span class="text-gray-400 text-xs">asignados</span></div>`;
                    }
				},
				description: { title: 'Descripción', render: function (value) { return `<span class="text-gray-500 text-sm">${value}</span>`; } },
				date: { title: 'Creado' },
                actions: {
                    title: 'Acciones',
                    render: function(value, row) {
                        if(row.is_admin) return '<span class="text-gray-300 text-xs italic">Protegido</span>';
                        
                        var editUrl = "{{ route('admin.roles.edit', 0) }}".replace('/0', '/' + row.id);
                        var deleteUrl = "{{ route('admin.roles.destroy', 0) }}".replace('/0', '/' + row.id);
                        var csrfToken = '{{ csrf_token() }}';

                        return `
                            <div class="flex justify-end gap-2">
                                <a href="${editUrl}" class="btn btn-icon btn-sm btn-light-primary" title="Editar"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg></a>
                                <form action="${deleteUrl}" method="POST" onsubmit="return confirm('¿Estás seguro de eliminar este rol?');" style="display:inline;">
                                    <input type="hidden" name="_token" value="${csrfToken}">
                                    <input type="hidden" name="_method" value="DELETE">
                                    <button type="submit" class="btn btn-icon btn-sm btn-light-danger" title="Eliminar"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg></button>
                                </form>
                            </div>
                        `;
                    }
                }
			},
			pageSize: 10,
		});

        // BÚSQUEDA MANUAL (ENTER)
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_roles"]');
        if (searchInput) {
            searchInput.addEventListener('keyup', function (e) {
                if (e.key === 'Enter' || e.keyCode === 13) {
                    datatable.search(e.target.value);
                }
            });
        }

		return { init: function () { } };
	};

	return { init: function () { init(); } };
})();

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', function() { KTRolesTable.init(); });
} else {
	setTimeout(function() { KTRolesTable.init(); }, 100);
}
</script>
@endsection