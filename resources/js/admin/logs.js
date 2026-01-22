'use strict';

// 1. LEER CONFIGURACIÓN (Puente PHP -> JS)
const configEl = document.getElementById('logs-config');
const API_URL = configEl ? configEl.dataset.apiUrl : '';

var KTLogsTable = (function () {
    var init = function () {
        // Validación de dependencia (Metronic)
        if (typeof window.KTDataTable === 'undefined') {
            setTimeout(init, 100);
            return;
        }

        var datatableEl = document.getElementById('kt_datatable_logs');
        if (!datatableEl) return;

        // 2. INICIALIZAR TABLA
        var datatable = new KTDataTable(datatableEl, {
            apiEndpoint: API_URL, // Usamos la variable leída del DOM
            requestMethod: 'GET',
            search: {
                delay: 400,
                key: 'search'
            },
            mapResponse: function (response) { return response; },
            columns: {
                user: {
                    title: 'Usuario',
                    render: function (value, row) {
                        var stateClass = row.user.is_guest ? 'bg-gray-100 text-gray-600' : 'bg-blue-50 text-blue-600';
                        return `
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm ${stateClass}">
                                    ${row.user.avatar}
                                </div>
                                <div class="flex flex-col">
                                    <span class="text-gray-800 font-semibold text-sm cursor-pointer">
                                        ${row.user.name}
                                    </span>
                                    <span class="text-gray-400 text-xs">${row.user.email}</span>
                                </div>
                            </div>`;
                    }
                },
                ip_info: {
                    title: 'IP Info',
                    render: function (value, row) {
                        return `<div class="flex flex-col"><span class="text-gray-800 font-medium text-sm">${row.ip_info.ip}</span><span class="text-gray-400 text-xs" title="${row.user_agent}">${row.ip_info.agent}</span></div>`;
                    }
                },
                status: {
                    title: 'Estado',
                    render: function (value, row) {
                        var badgeClass = row.status === 'success' ? 'bg-green-100 text-green-700 border-green-200' : 'bg-red-100 text-red-700 border-red-200';
                        return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ${badgeClass}">${row.status_label}</span>`;
                    },
                },
                message: {
                    title: 'Mensaje',
                    render: function (value) { return `<span class="text-gray-600 text-sm">${value || '-'}</span>`; },
                },
                date: {
                    title: 'Fecha',
                    render: function (value, row) {
                        return `<div class="flex flex-col"><span class="text-gray-800 text-sm">${row.date}</span><span class="text-gray-400 text-xs">${row.date_human}</span></div>`;
                    }
                },
            },
            pageSize: 10,
        });

        // 3. BUSCADOR MANUAL (Solo Enter)
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_logs"]');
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

// Inicialización segura
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { KTLogsTable.init(); });
} else {
    KTLogsTable.init();
}