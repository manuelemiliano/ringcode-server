'use strict';

// 1. LEER CONFIGURACIÓN
const configEl = document.getElementById('permissions-config');
const API_URL = configEl ? configEl.dataset.apiUrl : '';
const EDIT_URL_TEMPLATE = configEl ? configEl.dataset.editUrl : '';
const DESTROY_URL_TEMPLATE = configEl ? configEl.dataset.destroyUrl : '';
const POLICIES_URL = configEl ? (configEl.dataset.policiesUrl || '') : '';

var KTPermissionsTable = (function () {
    var init = function () {
        if (typeof window.KTDataTable === 'undefined') {
            setTimeout(init, 100);
            return;
        }

        var datatableEl = document.getElementById('kt_datatable_permissions');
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
                    title: 'Permiso',
                    render: function (value, row) {
                        return `<div class="flex flex-col"><span class="font-bold text-gray-800">${value}</span><span class="text-gray-400 text-xs">${row.description || ''}</span></div>`;
                    }
                },
                slug: { 
                    title: 'Slug', 
                    render: function(val) { 
                        return `<code class="bg-gray-100 text-pink-600 px-2 py-1 rounded text-xs">${val}</code>`; 
                    } 
                },
                module: { title: 'Módulo' },
                auditable: {
                    title: 'Auditable',
                    render: function (val, row) {
                        if (!val) {
                            return '<span class="text-gray-300 text-xs">No</span>';
                        }
                        var policyBtn = POLICIES_URL
                            ? `<a href="${POLICIES_URL}?permission_slug=${encodeURIComponent(row.slug)}" class="ms-2 text-[11px] text-primary hover:underline" title="Configurar política de captura">Configurar política</a>`
                            : '';
                        return `<div class="flex items-center flex-wrap gap-1"><span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Sí</span>${policyBtn}</div>`;
                    }
                },
                es_delegable: {
                    title: 'Delegable',
                    render: function (val) {
                        if (!val) {
                            return '<span class="text-gray-300 text-xs">No</span>';
                        }
                        return '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">Sí</span>';
                    }
                },
                actions: {
                    title: 'Acciones',
                    render: function(value, row) {
                        // Reemplazar ID dummy
                        var editUrl = EDIT_URL_TEMPLATE.replace('/0', '/' + row.id);
                        var deleteUrl = DESTROY_URL_TEMPLATE.replace('/0', '/' + row.id);

                        return `
                            <div class="flex justify-end items-center gap-2">
                                <a href="${editUrl}" class="group p-2 rounded-md hover:bg-blue-50 transition" title="Editar">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                </a>
                                <!-- Botón Eliminar (Llamada Global) -->
                                <button class="btn btn-icon btn-sm btn-light-danger" onclick="window.confirmDelete('${deleteUrl}')">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </button>
                            </div>`;
                    }
                }
            },
            pageSize: 10,
        });

        // 3. BUSCADOR MANUAL
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_permissions"]');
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
    document.addEventListener('DOMContentLoaded', function() { KTPermissionsTable.init(); });
} else {
    KTPermissionsTable.init();
}