'use strict';

const initOrganigramaAreas = () => {
    if (typeof window.KTDataTable === 'undefined') {
        setTimeout(initOrganigramaAreas, 100);
        return;
    }

    const configEl = document.getElementById('org-areas-config');
    if (!configEl) return;

    const cfg = {
        readOnly: configEl.dataset.readOnly === '1',
        depApi: configEl.dataset.depApi || '',
        depStore: configEl.dataset.depStore || '',
        depUpdate: configEl.dataset.depUpdate || '',
        depDestroy: configEl.dataset.depDestroy || '',
        areaApi: configEl.dataset.areaApi || '',
        areaStore: configEl.dataset.areaStore || '',
        areaUpdate: configEl.dataset.areaUpdate || '',
        areaDestroy: configEl.dataset.areaDestroy || '',
        puestoApi: configEl.dataset.puestoApi || '',
        puestoStore: configEl.dataset.puestoStore || '',
        puestoUpdate: configEl.dataset.puestoUpdate || '',
        puestoDestroy: configEl.dataset.puestoDestroy || '',
        asigApi: configEl.dataset.asigApi || '',
        asigStore: configEl.dataset.asigStore || '',
        asigUpdate: configEl.dataset.asigUpdate || '',
        asigDestroy: configEl.dataset.asigDestroy || '',
        today: configEl.dataset.today || '',
        titularesMap: (() => {
            try {
                return JSON.parse(configEl.dataset.titularesMap || '{}');
            } catch {
                return {};
            }
        })(),
    };

    const escapeHtml = (str) => {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    const setKtSelectValue = (el, value) => {
        if (!el) return;
        el.value = value !== null && value !== undefined ? String(value) : '';
        if (window.KTSelect && typeof window.KTSelect.getInstance === 'function') {
            const instance = window.KTSelect.getInstance(el);
            if (instance && typeof instance.update === 'function') {
                instance.update();
            }
        }
        el.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const modoAsignacionesSelect = document.getElementById('modo_asignaciones_select');
    const modoAsignacionesValue = document.getElementById('modo_asignaciones_value');
    const sincronizarModoAsignaciones = () => {
        if (modoAsignacionesSelect && modoAsignacionesValue) {
            modoAsignacionesValue.value = modoAsignacionesSelect.value === '1' ? '1' : '0';
        }
    };
    modoAsignacionesSelect?.addEventListener('change', sincronizarModoAsignaciones);
    modoAsignacionesSelect?.addEventListener('input', sincronizarModoAsignaciones);
    modoAsignacionesSelect?.form?.addEventListener('submit', sincronizarModoAsignaciones);
    sincronizarModoAsignaciones();

    const showModal = (id) => {
        const modalEl = document.getElementById(id);
        if (!modalEl) return;
        if (window.KTModal && typeof window.KTModal.getOrCreateInstance === 'function') {
            window.KTModal.getOrCreateInstance(modalEl).show();
        } else {
            modalEl.classList.add('open');
            modalEl.style.display = 'flex';
        }
    };

    const bindLiveSearch = (inputSelector, datatable) => {
        const input = document.querySelector(inputSelector);
        if (!input || !datatable) return;
        let timer = null;
        input.addEventListener('input', (e) => {
            clearTimeout(timer);
            timer = setTimeout(() => datatable.search(e.target.value), 350);
        });
        input.addEventListener('keyup', (e) => {
            if (e.key === 'Enter') {
                clearTimeout(timer);
                datatable.search(e.target.value);
            }
        });
    };

    // 1. DataTable: Dependencias
    const depEl = document.getElementById('kt_datatable_dependencias');
    if (depEl && window.KTDataTable) {
        const dtDeps = new window.KTDataTable(depEl, {
            apiEndpoint: cfg.depApi,
            requestMethod: 'GET',
            search: { delay: 350, key: 'search' },
            mapResponse: (response) => response,
            columns: {
                codigo: {
                    title: 'Código',
                    render: (val) => `<code class="bg-muted px-2 py-0.5 rounded text-xs font-mono">${escapeHtml(val)}</code>`,
                },
                siglas: {
                    title: 'Siglas',
                    render: (val) => `<span class="text-sm">${escapeHtml(val || '—')}</span>`,
                },
                nombre: {
                    title: 'Nombre',
                    render: (val) => `<span class="font-medium text-mono">${escapeHtml(val)}</span>`,
                },
                areas_count: {
                    title: 'Áreas',
                    render: (val) => `<span class="kt-badge kt-badge-outline kt-badge-primary kt-badge-sm">${escapeHtml(val)}</span>`,
                },
                activo: {
                    title: 'Estado',
                    render: (val) => val
                        ? '<span class="kt-badge kt-badge-success kt-badge-sm">Activa</span>'
                        : '<span class="kt-badge kt-badge-secondary kt-badge-sm">Inactiva</span>',
                },
                actions: {
                    title: 'Acciones',
                    render: (_val, row) => {
                        if (cfg.readOnly) {
                            return '<div class="flex justify-end"><span class="text-xs text-secondary-foreground">Solo lectura (SSO)</span></div>';
                        }
                        const rowJson = JSON.stringify(row).replace(/"/g, '&quot;');
                        const deleteUrl = cfg.depDestroy.replace(/\/0$/, '/' + row.id);
                        return `
                            <div class="flex justify-end gap-1.5">
                                <button type="button" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Editar" onclick="window.editDependencia(${rowJson})">
                                    <i class="ki-outline ki-pencil"></i>
                                </button>
                                <button type="button" class="kt-btn kt-btn-destructive kt-btn-icon kt-btn-sm" title="Eliminar" onclick="window.confirmAreasDelete('${deleteUrl}', '¿Eliminar la dependencia ${escapeHtml(row.nombre)}?')">
                                    <i class="ki-outline ki-trash"></i>
                                </button>
                            </div>`;
                    },
                },
            },
            pageSize: 10,
        });
        bindLiveSearch('[data-kt-datatable-search="#kt_datatable_dependencias"]', dtDeps);
    }

    // 2. DataTable: Áreas / Unidades
    const areaEl = document.getElementById('kt_datatable_areas');
    if (areaEl && window.KTDataTable) {
        const dtAreas = new window.KTDataTable(areaEl, {
            apiEndpoint: cfg.areaApi,
            requestMethod: 'GET',
            search: { delay: 350, key: 'search' },
            mapResponse: (response) => response,
            columns: {
                codigo: {
                    title: 'Código',
                    render: (val) => `<code class="bg-muted px-2 py-0.5 rounded text-xs font-mono">${escapeHtml(val)}</code>`,
                },
                nombre: {
                    title: 'Nombre',
                    render: (val, row) => `<span class="font-medium text-mono">${escapeHtml(val)}</span>${row.siglas ? ` <span class="text-xs text-secondary-foreground">(${escapeHtml(row.siglas)})</span>` : ''}`,
                },
                dependencia_nombre: {
                    title: 'Dependencia',
                    render: (val) => `<span class="text-xs">${escapeHtml(val)}</span>`,
                },
                area_padre_nombre: {
                    title: 'Área padre',
                    render: (val) => `<span class="text-xs">${escapeHtml(val)}</span>`,
                },
                tipo_unidad_etiqueta: {
                    title: 'Tipo',
                    render: (val, row) => `<span class="text-xs">${escapeHtml(val)}</span>${row.es_staff ? ' <span class="kt-badge kt-badge-warning kt-badge-sm ms-1">Staff</span>' : ''}`,
                },
                nivel_jerarquico: {
                    title: 'Nivel',
                    render: (val) => `<span class="kt-badge kt-badge-outline kt-badge-primary kt-badge-sm">Nivel ${escapeHtml(val)}</span>`,
                },
                actions: {
                    title: 'Acciones',
                    render: (_val, row) => {
                        if (cfg.readOnly) {
                            return '<div class="flex justify-end"><span class="text-xs text-secondary-foreground">Solo lectura (SSO)</span></div>';
                        }
                        const rowJson = JSON.stringify(row).replace(/"/g, '&quot;');
                        const deleteUrl = cfg.areaDestroy.replace(/\/0$/, '/' + row.id);
                        return `
                            <div class="flex justify-end gap-1.5">
                                <button type="button" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Editar" onclick="window.editArea(${rowJson})">
                                    <i class="ki-outline ki-pencil"></i>
                                </button>
                                <button type="button" class="kt-btn kt-btn-destructive kt-btn-icon kt-btn-sm" title="Eliminar" onclick="window.confirmAreasDelete('${deleteUrl}', '¿Eliminar el área ${escapeHtml(row.nombre)} del borrador?')">
                                    <i class="ki-outline ki-trash"></i>
                                </button>
                            </div>`;
                    },
                },
            },
            pageSize: 10,
        });
        bindLiveSearch('[data-kt-datatable-search="#kt_datatable_areas"]', dtAreas);
    }

    // 3. DataTable: Puestos y Cargos
    const puestoEl = document.getElementById('kt_datatable_puestos');
    if (puestoEl && window.KTDataTable) {
        const dtPuestos = new window.KTDataTable(puestoEl, {
            apiEndpoint: cfg.puestoApi,
            requestMethod: 'GET',
            search: { delay: 350, key: 'search' },
            mapResponse: (response) => response,
            columns: {
                codigo: {
                    title: 'Código',
                    render: (val) => `<code class="bg-muted px-2 py-0.5 rounded text-xs font-mono">${escapeHtml(val)}</code>`,
                },
                nombre: {
                    title: 'Nombre',
                    render: (val) => `<span class="font-medium text-mono">${escapeHtml(val)}</span>`,
                },
                nivel_sugerido: {
                    title: 'Nivel sugerido',
                    render: (val) => `<span class="kt-badge kt-badge-outline kt-badge-primary kt-badge-sm">Nivel ${escapeHtml(val)}</span>`,
                },
                descripcion: {
                    title: 'Descripción',
                    render: (val) => `<span class="text-xs text-secondary-foreground">${escapeHtml(val || '—')}</span>`,
                },
                activo: {
                    title: 'Estado',
                    render: (val) => val
                        ? '<span class="kt-badge kt-badge-success kt-badge-sm">Activo</span>'
                        : '<span class="kt-badge kt-badge-secondary kt-badge-sm">Inactivo</span>',
                },
                actions: {
                    title: 'Acciones',
                    render: (_val, row) => {
                        if (cfg.readOnly) {
                            return '<div class="flex justify-end"><span class="text-xs text-secondary-foreground">Solo lectura (SSO)</span></div>';
                        }
                        const rowJson = JSON.stringify(row).replace(/"/g, '&quot;');
                        const deleteUrl = cfg.puestoDestroy.replace(/\/0$/, '/' + row.id);
                        return `
                            <div class="flex justify-end gap-1.5">
                                <button type="button" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Editar" onclick="window.editPuesto(${rowJson})">
                                    <i class="ki-outline ki-pencil"></i>
                                </button>
                                <button type="button" class="kt-btn kt-btn-destructive kt-btn-icon kt-btn-sm" title="Eliminar" onclick="window.confirmAreasDelete('${deleteUrl}', '¿Eliminar el puesto ${escapeHtml(row.nombre)}?')">
                                    <i class="ki-outline ki-trash"></i>
                                </button>
                            </div>`;
                    },
                },
            },
            pageSize: 10,
        });
        bindLiveSearch('[data-kt-datatable-search="#kt_datatable_puestos"]', dtPuestos);
    }

    // 4. DataTable: Adscripciones de Usuarios (con toggle de historial completo)
    const asigEl = document.getElementById('kt_datatable_asignaciones');
    const historialToggle = document.getElementById('toggle_historial_asignaciones');
    if (asigEl && window.KTDataTable) {
        const dtAsigs = new window.KTDataTable(asigEl, {
            apiEndpoint: cfg.asigApi,
            requestMethod: 'GET',
            search: { delay: 350, key: 'search' },
            mapRequest: (queryParams) => {
                if (historialToggle?.checked) {
                    queryParams.set('historial', '1');
                } else {
                    queryParams.delete('historial');
                }
                return queryParams;
            },
            mapResponse: (response) => response,
            columns: {
                area_nombre: {
                    title: 'Área',
                    render: (val, row) => `<div><div class="font-medium text-mono">${escapeHtml(val)}</div><div class="text-xs text-secondary-foreground">v${escapeHtml(row.version_numero)}</div></div>`,
                },
                usuario_nombre: {
                    title: 'Usuario',
                    render: (val, row) => `<div><div class="font-medium text-mono">${escapeHtml(val)}</div><div class="text-xs text-secondary-foreground">${escapeHtml(row.usuario_correo)}</div></div>`,
                },
                puesto_nombre: {
                    title: 'Puesto / Cargo',
                    render: (val) => `<span class="text-sm">${escapeHtml(val)}</span>`,
                },
                es_titular: {
                    title: 'Rol en área',
                    render: (val, row) => {
                        const rolBadge = val
                            ? '<span class="kt-badge kt-badge-primary kt-badge-sm">Titular</span>'
                            : '<span class="kt-badge kt-badge-secondary kt-badge-sm">Adscrito</span>';
                        const statusBadge = !row.activo
                            ? ' <span class="kt-badge kt-badge-outline kt-badge-secondary kt-badge-sm">Concluida</span>'
                            : '';
                        return rolBadge + statusBadge;
                    },
                },
                fecha_inicio: {
                    title: 'Vigencia',
                    render: (val, row) => `<span class="text-xs">${escapeHtml(val || '—')}${row.fecha_fin ? ' → ' + escapeHtml(row.fecha_fin) : ' → Actual'}</span>`,
                },
                actions: {
                    title: 'Acciones',
                    render: (_val, row) => {
                        const docBtn = row.documento_url
                            ? `<a href="${escapeHtml(row.documento_url)}" target="_blank" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Descargar documento de aval (${escapeHtml(row.documento_numero || 'PDF')})">
                                    <i class="ki-outline ki-file-down"></i>
                               </a>`
                            : '';

                        if (cfg.readOnly || !row.editable) {
                            const label = cfg.readOnly
                                ? 'Solo lectura (SSO)'
                                : (row.eliminado || !row.activo ? 'Histórico' : 'Inmutable');
                            return `<div class="flex items-center justify-end gap-1.5">${docBtn}<span class="text-xs text-secondary-foreground">${label}</span></div>`;
                        }
                        const rowJson = JSON.stringify(row).replace(/"/g, '&quot;');
                        const deleteUrl = cfg.asigDestroy.replace(/\/0$/, '/' + row.id);
                        return `
                            <div class="flex justify-end gap-1.5">
                                ${docBtn}
                                <button type="button" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Editar" onclick="window.editAsignacion(${rowJson})">
                                    <i class="ki-outline ki-pencil"></i>
                                </button>
                                <button type="button" class="kt-btn kt-btn-destructive kt-btn-icon kt-btn-sm" title="Concluir adscripción (baja lógica)" onclick="window.confirmAreasDelete('${deleteUrl}', '¿Concluir la adscripción de ${escapeHtml(row.usuario_nombre)}? Se conservará en el historial.')">
                                    <i class="ki-outline ki-trash"></i>
                                </button>
                            </div>`;
                    },
                },
            },
            pageSize: 10,
        });
        bindLiveSearch('[data-kt-datatable-search="#kt_datatable_asignaciones"]', dtAsigs);
        historialToggle?.addEventListener('change', () => dtAsigs.reload());
    }

    // --- Modales ---
    window.openDependenciaModal = () => {
        const form = document.getElementById('form_dependencia');
        form.reset();
        form.action = cfg.depStore;
        document.getElementById('dep_form_method').value = 'POST';
        document.getElementById('modal_dep_title').textContent = 'Nueva Dependencia';
        setKtSelectValue(document.getElementById('dep_activo'), '1');
        showModal('modal_dependencia');
    };

    window.editDependencia = (row) => {
        const form = document.getElementById('form_dependencia');
        form.action = cfg.depUpdate.replace(/\/0$/, '/' + row.id);
        document.getElementById('dep_form_method').value = 'PUT';
        document.getElementById('modal_dep_title').textContent = `Editar Dependencia: ${row.nombre}`;
        document.getElementById('dep_codigo').value = row.codigo || '';
        document.getElementById('dep_siglas').value = row.siglas || '';
        document.getElementById('dep_nombre').value = row.nombre || '';
        setKtSelectValue(document.getElementById('dep_activo'), row.activo ? '1' : '0');
        const pwd = document.getElementById('dep_password');
        if (pwd) pwd.value = '';
        showModal('modal_dependencia');
    };

    window.openAreaModal = () => {
        const form = document.getElementById('form_area');
        form.reset();
        form.action = cfg.areaStore;
        document.getElementById('area_form_method').value = 'POST';
        document.getElementById('modal_area_title').textContent = 'Nueva Área / Unidad';
        setKtSelectValue(document.getElementById('area_dependencia_id'), '');
        setKtSelectValue(document.getElementById('area_padre_id'), '');
        setKtSelectValue(document.getElementById('area_tipo_unidad_id'), '');
        setKtSelectValue(document.getElementById('area_nivel_jerarquico'), '1');
        setKtSelectValue(document.getElementById('area_activo'), '1');
        showModal('modal_area');
    };

    window.editArea = (row) => {
        const form = document.getElementById('form_area');
        form.action = cfg.areaUpdate.replace(/\/0$/, '/' + row.id);
        document.getElementById('area_form_method').value = 'PUT';
        document.getElementById('modal_area_title').textContent = `Editar Área: ${row.nombre}`;
        document.getElementById('area_codigo').value = row.codigo || '';
        document.getElementById('area_siglas').value = row.siglas || '';
        document.getElementById('area_nombre').value = row.nombre || '';
        setKtSelectValue(document.getElementById('area_dependencia_id'), row.dependencia_id || '');
        setKtSelectValue(document.getElementById('area_padre_id'), row.area_padre_id || '');
        setKtSelectValue(document.getElementById('area_tipo_unidad_id'), row.tipo_unidad_id || '');
        setKtSelectValue(document.getElementById('area_nivel_jerarquico'), row.nivel_jerarquico || 1);
        setKtSelectValue(document.getElementById('area_activo'), row.activo ? '1' : '0');
        const pwd = document.getElementById('area_password');
        if (pwd) pwd.value = '';
        showModal('modal_area');
    };

    window.openPuestoModal = () => {
        const form = document.getElementById('form_puesto');
        form.reset();
        form.action = cfg.puestoStore;
        document.getElementById('puesto_form_method').value = 'POST';
        document.getElementById('modal_puesto_title').textContent = 'Nuevo Puesto / Cargo';
        setKtSelectValue(document.getElementById('puesto_nivel_sugerido'), '1');
        setKtSelectValue(document.getElementById('puesto_activo'), '1');
        showModal('modal_puesto');
    };

    window.editPuesto = (row) => {
        const form = document.getElementById('form_puesto');
        form.action = cfg.puestoUpdate.replace(/\/0$/, '/' + row.id);
        document.getElementById('puesto_form_method').value = 'PUT';
        document.getElementById('modal_puesto_title').textContent = `Editar Puesto: ${row.nombre}`;
        document.getElementById('puesto_codigo').value = row.codigo || '';
        document.getElementById('puesto_nombre').value = row.nombre || '';
        document.getElementById('puesto_descripcion').value = row.descripcion || '';
        setKtSelectValue(document.getElementById('puesto_nivel_sugerido'), row.nivel_sugerido ?? 1);
        setKtSelectValue(document.getElementById('puesto_activo'), row.activo ? '1' : '0');
        showModal('modal_puesto');
    };

    const syncEncargadoDespachoNotice = () => {
        const noticeEl = document.getElementById('encargado_despacho_notice');
        const textoEl = document.getElementById('encargado_despacho_texto');
        if (!noticeEl || !textoEl) return;

        const usuarioId = String(document.getElementById('asig_usuario_id')?.value || '');
        const areaId = Number(document.getElementById('asig_area_id')?.value || 0);
        const esTitular = document.getElementById('asig_es_titular')?.value === '1';

        const areasTitular = Array.isArray(cfg.titularesMap?.[usuarioId]) ? cfg.titularesMap[usuarioId] : [];
        const otras = areasTitular.filter((a) => Number(a.area_id) !== areaId);

        if (esTitular && usuarioId !== '' && otras.length > 0) {
            const nombres = otras.map((a) => a.area_nombre).join(', ');
            textoEl.textContent = `Este usuario ya es titular de: ${nombres}.`;
            noticeEl.classList.remove('hidden');
        } else {
            noticeEl.classList.add('hidden');
            const defaultRadio = document.querySelector('input[name="cerrar_titularidad_anterior"][value="0"]');
            if (defaultRadio) defaultRadio.checked = true;
        }
    };

    ['asig_area_id', 'asig_usuario_id', 'asig_es_titular'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', syncEncargadoDespachoNotice);
    });

    window.openAsignacionModal = () => {
        const form = document.getElementById('form_asignacion');
        form.reset();
        form.action = cfg.asigStore;
        document.getElementById('asig_form_method').value = 'POST';
        document.getElementById('modal_asig_title').textContent = 'Nueva Adscripción de Usuario';
        document.getElementById('asig_fecha_inicio').value = cfg.today;
        document.getElementById('asig_fecha_fin').value = '';
        setKtSelectValue(document.getElementById('asig_area_id'), '');
        setKtSelectValue(document.getElementById('asig_usuario_id'), '');
        setKtSelectValue(document.getElementById('asig_puesto_cargo_id'), '');
        setKtSelectValue(document.getElementById('asig_es_titular'), '0');
        setKtSelectValue(document.getElementById('asig_activo'), '1');
        syncEncargadoDespachoNotice();
        showModal('modal_asignacion');
    };

    window.editAsignacion = (row) => {
        const form = document.getElementById('form_asignacion');
        form.action = cfg.asigUpdate.replace(/\/0$/, '/' + row.id);
        document.getElementById('asig_form_method').value = 'PUT';
        document.getElementById('modal_asig_title').textContent = `Editar Adscripción: ${row.usuario_nombre}`;
        document.getElementById('asig_fecha_inicio').value = row.fecha_inicio || '';
        document.getElementById('asig_fecha_fin').value = row.fecha_fin || '';
        const docNum = document.getElementById('asig_documento_numero');
        const docFecha = document.getElementById('asig_documento_fecha');
        const docPdf = document.getElementById('asig_documento_pdf');
        if (docNum) docNum.value = row.documento_numero || '';
        if (docFecha) docFecha.value = row.documento_fecha || '';
        if (docPdf) docPdf.required = false;
        setKtSelectValue(document.getElementById('asig_area_id'), row.area_id || '');
        setKtSelectValue(document.getElementById('asig_usuario_id'), row.usuario_id || '');
        setKtSelectValue(document.getElementById('asig_puesto_cargo_id'), row.puesto_cargo_id || '');
        setKtSelectValue(document.getElementById('asig_es_titular'), row.es_titular ? '1' : '0');
        setKtSelectValue(document.getElementById('asig_activo'), row.activo ? '1' : '0');
        const pwd = document.getElementById('asig_password');
        if (pwd) pwd.value = '';
        syncEncargadoDespachoNotice();
        showModal('modal_asignacion');
    };

    window.openIntercambioTitularesModal = () => {
        setKtSelectValue(document.getElementById('swap_area_a_id'), '');
        setKtSelectValue(document.getElementById('swap_area_b_id'), '');
        showModal('modal_intercambio_titulares');
    };

    window.openModoAsignacionesModal = () => {
        showModal('modal_modo_asignaciones');
    };

    window.confirmAreasDelete = (url, message) => {
        const form = document.getElementById('form_delete_generic');
        form.action = url;
        document.getElementById('delete_confirm_message').textContent = message;
        const pwd = document.getElementById('delete_password');
        if (pwd) pwd.value = '';
        showModal('modal_delete_confirm');
    };
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initOrganigramaAreas);
} else {
    initOrganigramaAreas();
}
