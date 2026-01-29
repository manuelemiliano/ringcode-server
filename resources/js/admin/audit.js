'use strict';

var KTAuditTable = (function () {
    var init = function () {

        if (typeof window.KTDataTable === 'undefined') {
            console.warn('⏳ KTDataTable no está listo. Reintentando en 100ms...');
            setTimeout(init, 100);
            return;
        }
        var datatableEl = document.getElementById('kt_datatable_audit');
        var configEl = document.getElementById('audit-config');
        if (!datatableEl || !configEl) {
            return;
        }
        const API_URL = configEl.dataset.apiUrl;


        // 1. INICIALIZAR TABLA
        var datatable = new KTDataTable(datatableEl, {
            apiEndpoint: API_URL,
            requestMethod: 'GET',
            search: {
                delay: 400,
                key: 'search'
            },
            mapResponse: function (response) { return response; },
            columns: {
                date: { title: 'Fecha', render: function (val, row) { return `<div class="flex flex-col"><span class="text-gray-800 font-bold text-sm">${row.date}</span><span class="text-gray-400 text-xs">${row.date_human}</span></div>`; } },
                usuario: { title: 'Usuario', render: function (val, row) { var color = val === 'Invitado' ? 'text-gray-500' : 'text-blue-600 font-bold'; return `<span class="${color}">${val}</span><div class="text-xs text-gray-400" title="${row.ip}">${row.ip}</div>`; } },
                permiso: { title: 'Permiso', render: function (val) { return `<span class="kt-badge kt-badge-outline">${val}</span>`; } },
                nombre: { title: 'Accion', render: function (val) { return `<span class="text-gray-800 font-bold text-sm">${val}</span>`; } },
                details: { title: 'Detalles', render: function (val, row) { var methodColor = row.metodo === 'GET' ? 'text-blue-500' : (row.metodo === 'POST' ? 'text-green-500' : 'text-orange-500'); return `<div class="flex flex-col"><span class="font-mono text-xs ${methodColor} font-bold">${row.metodo}</span><span class="text-gray-600 text-xs truncate w-48" title="${row.full_url}">${row.url}</span></div>`; } },
                status: { title: 'Status', render: function (val) { var color = val >= 200 && val < 300 ? 'bg-green-100 text-green-800' : (val >= 300 && val < 400 ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800'); return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${color}">${val}</span>`; } },
                actions: { title: 'Payload', render: function (val, row) { var safeJson = encodeURIComponent(row.payload_json); return `<div class="flex justify-end"><button class="btn btn-icon btn-sm btn-light-info" onclick="showPayload('${safeJson}')" title="Ver Datos"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" /></svg></button></div>`; } }
            },
            pageSize: 10,
        });

        // 2. LISTENER USUARIO
        const filterUserSelect = document.getElementById('filter_user');
        if (filterUserSelect) {
            filterUserSelect.addEventListener('change', function () {
                const userId = this.value;
                if (userId) {
                    console.log('Filtro Usuario:', userId);
                    datatable.search('uid:' + userId);
                    // Limpiar los otros filtros visualmente
                    if (document.getElementById('kt_daterangepicker_1')) document.getElementById('kt_daterangepicker_1').value = '';
                } else {
                    datatable.search('');
                }
            });
        }

        // 4. LISTENER BUSCADOR TEXTO
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_audit"]');
        if (searchInput) {
            searchInput.addEventListener('keyup', function (e) {
                if (e.key === 'Enter') {
                    if (filterUserSelect) filterUserSelect.value = '';
                    if (dateInput) dateInput.value = '';
                    datatable.search(e.target.value);
                }
            });
        }

        // 5. CARGA INICIAL
        const urlParams = new URLSearchParams(window.location.search);
        const initialUserId = urlParams.get('user_id');
        if (initialUserId) {
            datatable.search('uid:' + initialUserId);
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
    document.addEventListener('DOMContentLoaded', function () { KTAuditTable.init(); });
} else {
    KTAuditTable.init();
}