'use strict';

// 1. LEER CONFIGURACIÓN
const configEl = document.getElementById('legal-config');
const API_URL = configEl ? configEl.dataset.apiUrl : '';
const SHOW_URL_TEMPLATE = configEl ? configEl.dataset.showUrl : '';

var KTLegalTable = (function () {
    var init = function () {
        // Validación de dependencia
        if (typeof window.KTDataTable === 'undefined') {
            setTimeout(init, 100);
            return;
        }

        var datatableEl = document.getElementById('kt_datatable_legal');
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
                nombre: {
                    title: 'Documento',
                    render: function (value, row) {
                        return `
                            <div class="flex flex-col">
                                <span class="font-bold text-gray-800 hover:text-blue-600 cursor-pointer">${value}</span>
                                <code class="text-xs text-pink-600 bg-gray-100 px-1 rounded w-fit mt-1">${row.slug}</code>
                            </div>`;
                    }
                },
                tipo: { 
                    title: 'Tipo',
                    render: function(val) {
                        return `<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-700">${val}</span>`;
                    }
                },
                version_actual: {
                    title: 'Estado / Versión',
                    render: function(val, row) {
                        // CASO 1: Solo borrador inicial
                        if (!row.v_publica && row.status_ultimo === 'DOC_BORRADOR') {
                            return `<span class="badge badge-light-warning">Borrador v${row.v_ultima}</span>`;
                        }

                        // CASO 2: Todo estable (Vigente == Última)
                        if (row.v_publica === row.v_ultima && row.status_ultimo === 'DOC_PUBLICADO') {
                            return `<span class="badge badge-light-success">Vigente v${row.v_publica}</span>`;
                        }

                        // CASO 3: Publicado pero editando nueva versión
                        if (row.v_publica && row.v_publica !== row.v_ultima) {
                            return `
                                <div class="flex flex-col gap-1">
                                    <span class="badge badge-light-success">Vigente v${row.v_publica}</span>
                                    <span class="badge badge-light-warning border border-warning dashed text-xs">
                                        <i class="ki-outline ki-pencil text-yellow-600 text-xs mr-1"></i> Editando v${row.v_ultima}
                                    </span>
                                </div>
                            `;
                        }

                        // Fallback
                        return `<span class="badge badge-light-secondary">${row.v_ultima}</span>`;
                    }
                },
                roles_names: {
                    title: 'Audiencia',
                    render: function(val, row) {
                        let text = val.length > 30 ? val.substring(0, 30) + '...' : val;
                        return `<span class="text-gray-600 text-sm" title="${val}">${text} <span class="text-xs text-gray-400">(${row.roles_count})</span></span>`;
                    }
                },
                obligatorio: {
                    title: 'Requerido',
                    render: function(val) {
                        return val 
                            ? '<span class="text-red-600 font-bold text-xs">OBLIGATORIO</span>'
                            : '<span class="text-gray-400 text-xs">Opcional</span>';
                    }
                },
                actions: {
                    title: 'Acciones',
                    render: function(value, row) {
                        // Usamos la plantilla de URL pasada desde Blade
                        var showUrl = SHOW_URL_TEMPLATE.replace('/0', '/' + row.id);
                        
                        return `
                            <div class="flex justify-end gap-2">
                                <a href="${showUrl}" class="group p-2 rounded-md hover:bg-blue-50 transition" title="Ver / Publicar">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </a>
                            </div>`;
                    }
                }
            },
            pageSize: 10,
        });

        // 3. BUSCADOR MANUAL
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_legal"]');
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

// Inicialización
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() { KTLegalTable.init(); });
} else {
    KTLegalTable.init();
}