'use strict';

var KTAuditTable = (function () {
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

    function collectFilterParams() {
        var params = new URLSearchParams();
        var map = {
            correlation_id: document.getElementById('filter_correlation_id')?.value?.trim() || '',
            modulo: document.getElementById('filter_modulo')?.value?.trim() || '',
            permiso: document.getElementById('filter_permiso')?.value?.trim() || '',
            canal: document.getElementById('filter_canal')?.value?.trim() || '',
            ip: document.getElementById('filter_ip')?.value?.trim() || '',
            legal_hold: document.getElementById('filter_legal_hold')?.value?.trim() || '',
            date_from: document.getElementById('filter_date_from')?.value?.trim() || '',
            date_to: document.getElementById('filter_date_to')?.value?.trim() || '',
        };

        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_audit"]');
        if (searchInput && searchInput.value.trim() !== '') {
            params.set('search', searchInput.value.trim());
        }

        var preselectedUserId = configEl?.dataset.preselectedUserId || '';
        if (preselectedUserId !== '') {
            params.set('usuario_id', preselectedUserId);
        }

        Object.entries(map).forEach(function ([key, val]) {
            if (val !== '') {
                params.set(key, val);
            }
        });

        return params;
    }

    function buildEndpointWithFilters(baseUrl) {
        var params = collectFilterParams();
        var qs = params.toString();
        if (qs === '') {
            return baseUrl;
        }
        return baseUrl + (baseUrl.includes('?') ? '&' : '?') + qs;
    }

    function reloadTable() {
        if (!datatable || !configEl) return;
        datatable._config.apiEndpoint = buildEndpointWithFilters(configEl.dataset.apiUrl);
        datatable.reload();
    }

    var init = function () {
        if (typeof window.KTDataTable === 'undefined') {
            setTimeout(init, 100);
            return;
        }

        var datatableEl = document.getElementById('kt_datatable_audit');
        configEl = document.getElementById('audit-config');
        if (!datatableEl || !configEl) {
            return;
        }

        var initialEndpoint = buildEndpointWithFilters(configEl.dataset.apiUrl);

        datatable = new KTDataTable(datatableEl, {
            apiEndpoint: initialEndpoint,
            requestMethod: 'GET',
            search: {
                delay: 400,
                key: 'search',
            },
            mapResponse: function (response) {
                return response;
            },
            columns: {
                date: {
                    title: 'Fecha',
                    render: function (val, row) {
                        return `<div class="flex flex-col"><span class="text-gray-800 font-bold text-xs">${escapeHtml(row.date)}</span><span class="text-gray-400 text-[11px]">${escapeHtml(row.date_human)}</span></div>`;
                    },
                },
                usuario: {
                    title: 'Usuario / IP',
                    render: function (val, row) {
                        var color = val === 'Invitado' ? 'text-gray-500' : 'text-blue-600 font-bold';
                        return `<div class="flex flex-col"><span class="${color} text-xs">${escapeHtml(val)}</span><span class="text-[11px] font-mono text-gray-400">${escapeHtml(row.ip)}</span></div>`;
                    },
                },
                modulo: {
                    title: 'Módulo / Canal',
                    render: function (val, row) {
                        return `<div class="flex flex-col gap-1"><span class="text-xs font-medium text-gray-800">${escapeHtml(row.modulo || '-')}</span><span class="inline-flex w-fit px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 font-mono text-[10px]">${escapeHtml(row.canal || 'web')}</span></div>`;
                    },
                },
                permiso: {
                    title: 'Permiso / Evento',
                    render: function (val, row) {
                        var cidHtml = row.correlation_id
                            ? `<button type="button" onclick="window.filterByCorrelation('${escapeHtml(row.correlation_id)}')" class="text-[10px] font-mono text-blue-600 hover:underline text-left truncate max-w-[160px]" title="Ver Hilo Completo: ${escapeHtml(row.correlation_id)}">${escapeHtml(row.correlation_id)}</button>`
                            : '';
                        return `<div class="flex flex-col gap-0.5"><span class="kt-badge kt-badge-outline text-[11px] w-fit">${escapeHtml(row.permiso)}</span><span class="text-[11px] text-gray-500 truncate max-w-[170px]">${escapeHtml(row.nombre || '')}</span>${cidHtml}</div>`;
                    },
                },
                details: {
                    title: 'Detalles',
                    render: function (val, row) {
                        var methodColor = row.metodo === 'GET' ? 'text-blue-500' : (row.metodo === 'POST' ? 'text-green-600' : 'text-orange-600');
                        return `<div class="flex flex-col"><span class="font-mono text-xs ${methodColor} font-bold">${escapeHtml(row.metodo)}</span><span class="text-gray-600 text-xs truncate max-w-[220px]" title="${escapeHtml(row.full_url)}">${escapeHtml(row.url)}</span></div>`;
                    },
                },
                status: {
                    title: 'Estado',
                    render: function (val, row) {
                        var color = val >= 200 && val < 300 ? 'bg-green-100 text-green-800' : (val >= 300 && val < 400 ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800');
                        var badges = [`<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium ${color}">${escapeHtml(val)}</span>`];
                        if (row.has_diff) {
                            badges.push(`<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-indigo-100 text-indigo-800">Diff (${row.campos_modificados_count})</span>`);
                        }
                        if (row.has_hmac) {
                            badges.push('<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-emerald-100 text-emerald-800">HMAC</span>');
                        }
                        if (row.legal_hold) {
                            badges.push('<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-100 text-amber-900">Hold</span>');
                        }
                        return `<div class="flex flex-wrap gap-1">${badges.join('')}</div>`;
                    },
                },
                actions: {
                    title: 'Inspección',
                    render: function (val, row) {
                        var threadBtn = row.correlation_id
                            ? `<button type="button" class="kt-btn kt-btn-xs kt-btn-outline" onclick="window.filterByCorrelation('${escapeHtml(row.correlation_id)}')" title="Ver Hilo Completo"><i class="ki-filled ki-route"></i></button>`
                            : '';

                        return `
                            <div class="flex justify-end items-center gap-1.5">
                                <button type="button" class="kt-btn kt-btn-xs kt-btn-outline" onclick="window.inspectAuditEvent('${escapeHtml(row.id)}')" title="Vista Rápida (Diff / Payload)">
                                    <i class="ki-filled ki-code"></i>
                                </button>
                                ${threadBtn}
                                <a href="${escapeHtml(row.show_url)}" class="kt-btn kt-btn-xs kt-btn-primary" title="Inspector Completo">
                                    <i class="ki-filled ki-eye"></i>
                                </a>
                            </div>`;
                    },
                },
            },
            pageSize: 10,
        });

        // Filtros avanzados
        document.getElementById('btn_apply_filters')?.addEventListener('click', reloadTable);
        document.getElementById('btn_clear_filters')?.addEventListener('click', function () {
            ['filter_correlation_id', 'filter_modulo', 'filter_permiso', 'filter_canal', 'filter_ip', 'filter_legal_hold', 'filter_date_from', 'filter_date_to'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) {
                    el.value = '';
                    if (el.tagName === 'SELECT' && typeof window.KTSelect !== 'undefined') {
                        var inst = window.KTSelect.getInstance(el);
                        if (inst && typeof inst.update === 'function') {
                            inst.update();
                        }
                    }
                }
            });
            var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_audit"]');
            if (searchInput) searchInput.value = '';
            if (configEl) configEl.dataset.preselectedUserId = '';
            reloadTable();
        });

        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_audit"]');
        searchInput?.addEventListener('keyup', function (e) {
            if (e.key === 'Enter') {
                reloadTable();
            }
        });

        // Exportación CSV / JSON con auditoría automática
        function triggerExport(format) {
            var exportBase = configEl?.dataset.exportUrl || '';
            if (!exportBase) return;
            var params = collectFilterParams();
            params.set('format', format);
            window.location.href = exportBase + '?' + params.toString();
        }

        document.getElementById('btn_export_csv')?.addEventListener('click', function () { triggerExport('csv'); });
        document.getElementById('btn_export_json')?.addEventListener('click', function () { triggerExport('json'); });
    };

    window.filterByCorrelation = function (correlationId) {
        var input = document.getElementById('filter_correlation_id');
        if (input) {
            input.value = correlationId;
        }
        reloadTable();
    };

    window.inspectAuditEvent = async function (recordId) {
        if (!configEl) return;
        var url = (configEl.dataset.inspectUrlTemplate || '').replace('__ID__', encodeURIComponent(recordId));
        var modalEl = document.getElementById('modal_payload');
        var jsonEl = document.getElementById('json_content');
        var diffSection = document.getElementById('modal_diff_section');
        var diffBody = document.getElementById('modal_diff_body');
        var metaBar = document.getElementById('modal_meta_bar');
        var fullLink = document.getElementById('modal_full_link');

        try {
            var res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('No se pudo cargar el detalle del evento.');
            var data = await res.json();

            metaBar.innerHTML = `
                <span class="px-2 py-0.5 rounded bg-gray-100 font-mono">Modo: ${escapeHtml(data.politica_aplicada?.modo_captura || 'legacy')}</span>
                <span class="px-2 py-0.5 rounded bg-gray-100 font-mono">Canal: ${escapeHtml(data.canal || 'web')}</span>
                ${data.integridad?.has_hmac ? `<span class="px-2 py-0.5 rounded ${data.integridad.valid ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'} font-medium">HMAC: ${data.integridad.valid ? 'Válida' : 'Alterada'}</span>` : ''}
            `;

            if (Array.isArray(data.diff_rows) && data.diff_rows.length > 0) {
                diffSection.classList.remove('hidden');
                diffBody.innerHTML = data.diff_rows.map(function (r) {
                    var bg = r.tipo === 'added' ? 'bg-green-50' : (r.tipo === 'removed' ? 'bg-red-50' : 'bg-amber-50');
                    return `<tr class="${bg} border-b"><td class="p-2 font-mono font-semibold">${escapeHtml(r.campo)}</td><td class="p-2 font-mono break-all">${escapeHtml(r.antes)}</td><td class="p-2 font-mono break-all">${escapeHtml(r.despues)}</td></tr>`;
                }).join('');
            } else {
                diffSection.classList.add('hidden');
                diffBody.innerHTML = '';
            }

            jsonEl.textContent = data.payload_json || '{}';
            if (fullLink) {
                fullLink.href = url.replace(/\/json$/, '');
            }

            if (typeof window.KTModal !== 'undefined' && modalEl) {
                window.KTModal.getInstance(modalEl)?.show();
            }
        } catch (err) {
            if (typeof window.Swal !== 'undefined') {
                window.Swal.fire('Error', err.message || 'Error al inspeccionar evento.', 'error');
            }
        }
    };

    return { init: init };
})();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { KTAuditTable.init(); });
} else {
    KTAuditTable.init();
}
