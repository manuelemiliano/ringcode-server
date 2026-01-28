'use strict';

// 1. LEER CONFIGURACIÓN
const configEl = document.getElementById('users-config');
const API_URL = configEl ? configEl.dataset.apiUrl : '';
const EDIT_URL_TEMPLATE = configEl ? configEl.dataset.editUrl : '';
const DESTROY_URL_TEMPLATE = configEl ? configEl.dataset.destroyUrl : '';
const AUDIT_URL_TEMPLATE = configEl ? configEl.dataset.auditUrl : '';
const STORAGE_URL = configEl ? configEl.dataset.storageUrl : '/storage'; // Fallback
const MINIO_URL = configEl ? configEl.dataset.minioUrl : '/storage'; // Fallback

var KTUsersTable = (function () {
    var init = function () {
        if (typeof window.KTDataTable === 'undefined') {
            setTimeout(init, 100);
            return;
        }

        var datatableEl = document.getElementById('kt_datatable_users');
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
                    title: 'Usuario',
                    render: function (value, row) {
                        var avatarHtml = '';
                        if (row.avatar) {
                            // Usamos STORAGE_URL pasada desde PHP
                            avatarHtml = `<img src="${MINIO_URL}/${row.avatar}" class="w-10 kafuz h-10 rounded-full object-cover">`;
                        } else {
                            var initials = value.charAt(0).toUpperCase();
                            avatarHtml = `<div style="font-size:2em; color:blue;" class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center font-bold">${initials}</div>`;
                        }
                        return `
                            <div class="flex items-center gap-3">
                                ${avatarHtml}
                                <div class="flex flex-col">
                                    <span class="text-gray-800 font-semibold text-sm hover:text-blue-600 cursor-pointer">${value}</span>
                                    <span class="text-gray-400 text-xs">${row.email}</span>
                                </div>
                            </div>`;
                    }
                },
                roles: {
                    title: 'Roles',
                    render: function (value, row) {
                        if (!row.roles || row.roles.length === 0) return '<span class="text-gray-300 text-xs">-</span>';
                        var html = '';
                        row.roles.forEach(function (role) {
                            html += `<span class="mt-2 kt-badge kt-badge-primary kt-badge-outline rounded-[30px]"><span class="kt-badge-dot size-1.5"></span>${role.name}</span>`;
                        });
                        return html;
                    }
                },
                status: {
                    title: 'Estatus',
                    render: function (val, row) {
                        var color = 'bg-gray-100 text-gray-800';
                        if (val.includes('Activo')) color = 'bg-green-100 text-green-800';
                        if (val.includes('Suspendido') || val.includes('Bloqueado')) color = 'bg-red-100 text-red-800';
                        return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${color}">${val}</span>`;
                    }
                },
                created_at: { title: 'Alta' },
                actions: {
                    title: 'Acciones',
                    render: function (value, row) {
                        if (row.is_me) return '<span class="kt-badge kt-badge-outline kt-badge kt-badge-outline kt-badge-primary">Tu cuenta</span>';

                        var editUrl = EDIT_URL_TEMPLATE.replace('/0', '/' + row.id);
                        var deleteUrl = DESTROY_URL_TEMPLATE.replace('/0', '/' + row.id);
                        var auditUrl = AUDIT_URL_TEMPLATE + "?user_id=" + row.id;

                        return `
                            <div class="flex justify-end items-center gap-2">
                                <a href="${auditUrl}" class="group p-2 rounded-md hover:bg-yellow-50 transition" title="Ver Actividad">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </a>
                                <a href="${editUrl}" class="group p-2 rounded-md hover:bg-blue-50 transition">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                </a>
                                <button class="btn btn-icon btn-sm btn-light-danger" onclick="window.confirmDelete('${deleteUrl}')">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </button>
                            </div>`;
                    }
                }
            },
            pageSize: 10,
        });

        // 3. BUSCADOR MANUAL
        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_users"]');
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

// --- LÓGICA DE ELIMINACIÓN (Global) ---

window.confirmDelete = function (url) {
    const deleteForm = document.getElementById('delete_form_generic');
    if (deleteForm) deleteForm.action = url;

    const deleteModal = document.getElementById('modal_delete_confirm');
    if (typeof KTModal !== 'undefined') {
        const modal = KTModal.getInstance(deleteModal);
        modal?.show();
    }
}

window.submitDelete = function () {
    document.getElementById('delete_form_generic').submit();
}

// Inicialización
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { KTUsersTable.init(); });
} else {
    KTUsersTable.init();
}