'use strict';

var KTErrorsTable = (function () {
    var init = function () {

        if (typeof window.KTDataTable === 'undefined') {
            console.warn('⏳ KTDataTable no está listo. Reintentando en 100ms...');
            setTimeout(init, 100);
            return;
        }
        var datatableEl = document.getElementById('kt_datatable_errors');
        var configEl = document.getElementById('errors-config');
        if (!datatableEl || !configEl) {
            return;
        }
        const API_URL = configEl.dataset.apiUrl;


        // 1. INICIALIZAR TABLA
        var datatable = new KTDataTable(datatableEl, {
            apiEndpoint: API_URL,
            requestMethod: 'GET',
            // Configuración de búsqueda nativa
            search: {
                delay: 400,
                key: 'search', // Enviará ?search=valor
                input: document.querySelector('[data-kt-datatable-search="#kt_datatable_errors"]')
                // Vinculamos el input directamente aquí para que la librería maneje el evento básico
            },
            // Mapeo de respuesta (Vital para la paginación)
            mapResponse: function (response) {
                // Aseguramos que los números sean enteros
                return {
                    data: response.data,
                    totalCount: parseInt(response.totalCount),
                    page: parseInt(response.page),
                    pageSize: parseInt(response.pageSize),
                    totalPages: parseInt(response.totalPages)
                };
            },
            columns: {
                date: {
                    title: 'Fecha', render: function (val, row) {
                        return `<div class="flex flex-col"><span class="font-bold text-gray-800 text-sm">${row.date}</span><span class="text-gray-400 text-xs">${row.date_human}</span></div>`;
                    }
                },
                level_name: {
                    title: 'Nivel', render: function (val, row) {
                        let badgeClass = 'kt-badge kt-badge-sm kt-badge-outline kt-badge-primary';
                        if (val === 'ERROR') badgeClass = 'kt-badge kt-badge-sm kt-badge-outline kt-badge-mono';
                        if (val === 'CRITICAL' || val === 'EMERGENCY') badgeClass = 'kt-badge kt-badge-sm kt-badge-outline kt-badge-warning';
                        if (val === 'WARNING') badgeClass = 'kt-badge kt-badge-sm kt-badge-outline kt-badge-destructive';

                        return `<span class="badge ${badgeClass} font-bold">${val}</span>`;
                    }
                },
                level_code: {
                    title: 'Code', render: function (val, row) {
                        return `<span>${val}</span>`;
                    }
                },
                message: {
                    title: 'Mensaje', render: function (val, row) {
                        return `<span class="kt-badge kt-badge-stroke` +
                            `data-kt-tooltip-placement="bottom-start" ` +
                            `data-kt-tooltip="#popover_content${row.id}" ` +
                            `data-kt-tooltip-trigger="click"` +
                            `>${row.message}</span>` +
                            `<div id="popover_content${row.id}" class="kt-popover max-w-56">` +
                            `<div class="kt-popover-header">Mensaje</div>` +
                            `<div class="kt-popover-content json_code">${row.full_message}</div>` +
                            `</div>`;
                    }
                },
                user_id: {
                    title: 'Origen', render: function (val, row) {
                        return `<div class="flex flex-col">` +
                            `<span class="text-blue-600 font-bold text-xs">${val}</span>` +
                            `<span class="text-xs text-gray-400">Env: ${row.env}</span>` +
                            `<span class="text-xs text-gray-400">IP: ${row.server_ip}</span>` +
                            `</div>`;
                    }
                },
                payload_json: {
                    title: 'Trace', render: function (val, row) {
                        const json = encodeURIComponent(row.payload_json);
                        return `<div class="flex justify-end"><button class="btn btn-icon btn-sm btn-light-info" onclick="showPayload('${json}')" title="Ver Datos"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" /></svg></button></div>`;
                    }
                }
            },
            pageSize: 5,
            stateSave: false, // Desactivar caché local para evitar problemas
        });

        // 4. LISTENER BUSCADOR TEXTO
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_errors"]');
        if (searchInput) {
            // Desvinculamos el evento por defecto para evitar doble búsqueda
            // (Si usaste 'input' en la config, la librería busca al escribir. 
            // Si quieres SOLO Enter, quita 'input' de la config arriba y usa esto:)

            searchInput.addEventListener('keyup', function (e) {
                if (e.key === 'Enter') {
                    datatable.search(e.target.value);
                }
            });
        }
    };

    return { init: function () { init(); } };
})();

// Modal
window.showPayload = function (encodedJson) {
    var json = decodeURIComponent(encodedJson);
    document.getElementById('json_content').textContent = json;
    const modalPayload = document.getElementById('modal_payload');
    const modal = KTModal.getInstance(modalPayload);
    modal?.show();
}
window.closeModal = function () {
    document.getElementById('modal_payload').classList.add('hidden');
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { KTErrorsTable.init(); });
} else {
    KTErrorsTable.init();
}