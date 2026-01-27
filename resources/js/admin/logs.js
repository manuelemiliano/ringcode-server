'use strict';

// 1. LEER CONFIGURACIÓN (Puente PHP -> JS)
const configEl = document.getElementById('logs-config');
const API_URL = configEl ? configEl.dataset.apiUrl : '';
const MINIO_URL = configEl ? configEl.dataset.minioUrl : '/storage'; // Fallback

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
                        var avatarHtml = '';
                        if (row.user.avatar) {
                            // Usamos STORAGE_URL pasada desde PHP
                            avatarHtml = `<img src="${MINIO_URL}/${row.user.avatar}" class="w-10 kafuz h-10 rounded-full object-cover">`;
                        } else {
                            var initials = row.user.name.charAt(0).toUpperCase();
                            avatarHtml = `<div style="font-size:2em; color:blue;" class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center font-bold">${initials}</div>`;
                        }
                        return `
                            <div class="flex items-center gap-3">
                                ${avatarHtml}
                                <div class="flex flex-col">
                                    <span class="text-gray-800 font-semibold text-sm hover:text-blue-600 cursor-pointer">${row.user.name}</span>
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