'use strict';

// 1. LEER CONFIGURACIÓN
const configEl = document.getElementById('roles-config');
const API_URL = configEl ? configEl.dataset.apiUrl : '';
const EDIT_URL_TEMPLATE = configEl ? configEl.dataset.editUrl : '';
const DESTROY_URL_TEMPLATE = configEl ? configEl.dataset.destroyUrl : '';

var KTRolesTable = (function () {
    var init = function () {
        // Verificación de dependencia
        if (typeof window.KTDataTable === 'undefined') {
            setTimeout(init, 100);
            return;
        }

        var datatableEl = document.getElementById('kt_datatable_roles');
        if (!datatableEl) return;

        // 2. INICIALIZAR TABLA
        var datatable = new KTDataTable(datatableEl, {
            apiEndpoint: API_URL,
            requestMethod: 'GET',
            search: {
                delay: 400,
                key: 'search'
            },
            mapResponse: function (response) { return response; },
            columns: {
                name: {
                    title: 'Rol',
                    render: function (value, row) {
                        var badge = row.is_admin 
                            ? '<span class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-purple-100 text-purple-800">Sistema</span>' 
                            : '';
                        return `<span class="font-bold text-gray-800">${value}</span>${badge}`;
                    }
                },
                users: {
                    title: 'Usuarios',
                    render: function(value, row) {
                        // Usamos row.users_count
                        return `<div class="flex items-center gap-1">
                                    <span class="text-gray-600 font-bold">${row.users_count}</span>
                                    <span class="text-gray-400 text-xs">asignados</span>
                                </div>`;
                    }
                },
                description: { 
                    title: 'Descripción', 
                    render: function (value) { return `<span class="text-gray-500 text-sm">${value}</span>`; } 
                },
                date: { title: 'Creado' },
                actions: {
                    title: 'Acciones',
                    render: function(value, row) {
                        if(row.is_admin) return '<span class="text-gray-300 text-xs italic">Protegido</span>';
                        
                        // Construir URLs reemplazando el ID dummy '0'
                        var editUrl = EDIT_URL_TEMPLATE.replace('/0', '/' + row.id);
                        var deleteUrl = DESTROY_URL_TEMPLATE.replace('/0', '/' + row.id);

                        return `
                            <div class="flex justify-end gap-2">
                                <a href="${editUrl}" class="btn btn-icon btn-sm btn-light-primary" title="Editar">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                </a>
                                <!-- Botón Eliminar (Llamada Global) -->
                                <button class="btn btn-icon btn-sm btn-light-danger" onclick="window.confirmDelete('${deleteUrl}')">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </button>
                            </div>
                        `;
                    }
                }
            },
            pageSize: 10,
        });

        // 3. BUSCADOR MANUAL
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_roles"]');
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

// --- LÓGICA DE ELIMINACIÓN GLOBAL ---

window.confirmDelete = function(url) {
    const deleteForm = document.getElementById('delete_form_generic');
    if(deleteForm) deleteForm.action = url;
    
    const deleteModal = document.getElementById('modal_delete_confirm');
    if (typeof KTModal !== 'undefined') {
        const modal = KTModal.getInstance(deleteModal);
        modal?.show();
    }
}

window.submitDelete = function() {
    document.getElementById('delete_form_generic').submit();
}

// Inicialización
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() { KTRolesTable.init(); });
} else {
    KTRolesTable.init();
}