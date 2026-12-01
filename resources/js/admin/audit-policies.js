'use strict';

var KTAuditPoliciesTable = (function () {
    var datatable = null;
    var configEl = null;

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function buildEndpoint() {
        var baseUrl = configEl?.dataset.apiUrl || '';
        var params = new URLSearchParams();

        var scope = document.getElementById('policy_filter_scope')?.value || '';
        var mode = document.getElementById('policy_filter_mode')?.value || '';
        var permSlug = configEl?.dataset.permissionSlug || '';

        if (scope !== '') params.set('scope_type', scope);
        if (mode !== '') params.set('capture_mode', mode);
        if (permSlug !== '') params.set('permission_slug', permSlug);

        var qs = params.toString();
        return qs ? `${baseUrl}?${qs}` : baseUrl;
    }

    function reloadTable() {
        if (!datatable || !configEl) return;
        datatable._config.apiEndpoint = buildEndpoint();
        datatable.reload();
    }

    var init = function () {
        if (typeof window.KTDataTable === 'undefined') {
            setTimeout(init, 100);
            return;
        }

        var datatableEl = document.getElementById('kt_datatable_audit_policies');
        configEl = document.getElementById('audit-policies-config');
        if (!datatableEl || !configEl) return;

        datatable = new KTDataTable(datatableEl, {
            apiEndpoint: buildEndpoint(),
            requestMethod: 'GET',
            search: {
                delay: 350,
                key: 'search',
            },
            mapResponse: function (response) {
                return response;
            },
            columns: {
                name: {
                    title: 'Política',
                    render: function (val, row) {
                        var desc = row.description ? `<span class="text-xs text-gray-400 truncate max-w-[240px]">${escapeHtml(row.description)}</span>` : '';
                        return `<div class="flex flex-col"><span class="font-semibold text-gray-800 text-sm">${escapeHtml(row.name)}</span>${desc}</div>`;
                    },
                },
                scope_type: {
                    title: 'Alcance / Objetivo',
                    render: function (val, row) {
                        return `<div class="flex flex-col gap-1"><span class="text-xs font-medium text-gray-600">${escapeHtml(row.scope_label)}</span><code class="text-xs bg-gray-100 text-indigo-700 px-2 py-0.5 rounded w-fit">${escapeHtml(row.target)}</code></div>`;
                    },
                },
                capture_mode: {
                    title: 'Modo de Captura',
                    render: function (val, row) {
                        var holdBadge = row.legal_hold_default
                            ? '<span class="px-1.5 py-0.5 rounded text-[10px] bg-amber-100 text-amber-900">Legal Hold</span>'
                            : '';
                        var silentBadge = !row.is_auditable
                            ? '<span class="px-1.5 py-0.5 rounded text-[10px] bg-red-100 text-red-800">Suprimida</span>'
                            : '';
                        return `<div class="flex flex-wrap items-center gap-1"><span class="px-2 py-0.5 rounded text-xs bg-blue-50 text-blue-800 font-medium">${escapeHtml(row.capture_mode_label)}</span>${holdBadge}${silentBadge}</div>`;
                    },
                },
                sampling_rate: {
                    title: 'Muestreo / Retención',
                    render: function (val, row) {
                        var ret = row.retention_days ? `${row.retention_days} días` : 'Global';
                        return `<div class="text-xs font-mono text-gray-700">${escapeHtml(row.sampling_rate)}% GET · ${escapeHtml(ret)}</div>`;
                    },
                },
                is_active: {
                    title: 'Estado',
                    render: function (val, row) {
                        var cls = row.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500';
                        var lbl = row.is_active ? 'Activa' : 'Inactiva';
                        return `<button type="button" onclick="window.toggleAuditPolicy('${escapeHtml(row.toggle_url)}')" class="px-2.5 py-0.5 rounded-full text-xs font-medium ${cls}">${lbl}</button>`;
                    },
                },
                actions: {
                    title: 'Acciones',
                    render: function (val, row) {
                        return `
                            <div class="flex justify-end items-center gap-1.5">
                                <a href="${escapeHtml(row.edit_url)}" class="kt-btn kt-btn-xs kt-btn-outline" title="Editar política">
                                    <i class="ki-filled ki-pencil"></i>
                                </a>
                                <button type="button" onclick="window.deleteAuditPolicy('${escapeHtml(row.destroy_url)}', '${escapeHtml(row.name)}')" class="kt-btn kt-btn-xs kt-btn-outline text-red-600" title="Eliminar política">
                                    <i class="ki-filled ki-trash"></i>
                                </button>
                            </div>`;
                    },
                },
            },
            pageSize: 10,
        });

        document.getElementById('policy_filter_scope')?.addEventListener('change', reloadTable);
        document.getElementById('policy_filter_mode')?.addEventListener('change', reloadTable);

        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_audit_policies"]');
        searchInput?.addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                datatable.search(e.target.value);
            }
        });
    };

    window.toggleAuditPolicy = async function (url) {
        var csrf = configEl?.dataset.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        try {
            var res = await fetch(url, {
                method: 'PATCH',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                },
            });
            if (!res.ok) throw new Error('No se pudo cambiar el estado.');
            reloadTable();
        } catch (err) {
            if (typeof window.Swal !== 'undefined') {
                window.Swal.fire('Error', err.message, 'error');
            }
        }
    };

    window.deleteAuditPolicy = function (destroyUrl, name) {
        if (typeof window.Swal !== 'undefined') {
            window.Swal.fire({
                title: '¿Eliminar política?',
                text: `Se eliminará "${name}" y se invalidará la caché en Redis.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
            }).then(function (result) {
                if (result.isConfirmed) {
                    var form = document.getElementById('delete_policy_form');
                    if (form) {
                        form.action = destroyUrl;
                        form.submit();
                    }
                }
            });
            return;
        }

        var form = document.getElementById('delete_policy_form');
        if (form) {
            form.action = destroyUrl;
            form.submit();
        }
    };

    return { init: init };
})();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { KTAuditPoliciesTable.init(); });
} else {
    KTAuditPoliciesTable.init();
}
