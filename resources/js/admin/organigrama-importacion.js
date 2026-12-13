'use strict';

const initOrganigramaImportacion = () => {
    const configEl = document.getElementById('org-import-config');
    if (!configEl) return;

    const cfg = {
        validarUrl: configEl.dataset.validarUrl || '',
        aplicarUrl: configEl.dataset.aplicarUrl || '',
        csrf: configEl.dataset.csrf || '',
        requierePassword: configEl.dataset.requierePassword === '1',
    };

    const dropzone = document.getElementById('mermaid_dropzone');
    const fileInput = document.getElementById('mermaid_file_input');
    const filenameBadge = document.getElementById('dropzone_filename');
    const contentTextarea = document.getElementById('mermaid_content');
    const exampleHidden = document.getElementById('plantilla_ejemplo_hidden');

    const btnCargarEjemplo = document.getElementById('btn_cargar_ejemplo');
    const btnLimpiar = document.getElementById('btn_limpiar_mermaid');
    const btnValidar = document.getElementById('btn_validar_mermaid');
    const btnAutorizar = document.getElementById('btn_autorizar_aplicar');
    const btnCopiarPrompt = document.getElementById('btn_copiar_prompt');

    const previewCard = document.getElementById('preview_card');
    const statusBadge = document.getElementById('preview_status_badge');
    const summaryGrid = document.getElementById('preview_summary_grid');
    const errorsBox = document.getElementById('preview_errors_box');
    const errorsList = document.getElementById('preview_errors_list');
    const warningsBox = document.getElementById('preview_warnings_box');
    const warningsList = document.getElementById('preview_warnings_list');
    const tablesWrapper = document.getElementById('preview_tables_wrapper');
    const authorizeBox = document.getElementById('authorize_box');
    const applyPasswordWrap = document.getElementById('apply_password_wrapper');
    const applyPasswordInput = document.getElementById('apply_password');
    const applyResultBox = document.getElementById('apply_result_box');

    const preloaderOverlay = document.getElementById('import_preloader_overlay');
    const preloaderTitle = document.getElementById('preloader_title');
    const preloaderSubtitle = document.getElementById('preloader_subtitle');
    const preloaderBar = document.getElementById('preloader_bar');
    const preloaderStepsEl = document.getElementById('preloader_steps');

    let currentPreviewToken = null;
    let selectedFile = null;
    let preloaderTimer = null;
    let isOperationRunning = false;

    window.addEventListener('beforeunload', (e) => {
        if (isOperationRunning) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    const renderPreloaderSteps = (steps, activeIndex) => {
        if (!preloaderStepsEl) return;
        preloaderStepsEl.innerHTML = steps.map((label, i) => {
            const isDone = i < activeIndex;
            const isActive = i === activeIndex;
            const icon = isDone
                ? '<i class="ki-filled ki-check-circle text-sm" style="color: #16a34a;"></i>'
                : isActive
                    ? '<i class="ki-filled ki-loading text-sm" style="color: #2563eb;"></i>'
                    : '<i class="ki-outline ki-time text-sm" style="color: #94a3b8;"></i>';
            const textColor = isDone ? '#15803d' : (isActive ? '#0f172a' : '#64748b');
            const weight = isActive ? 'font-semibold' : 'font-normal';
            return `<li class="flex items-center gap-2 ${weight}" style="color: ${textColor};">${icon}<span>${escapeHtml(label)}</span></li>`;
        }).join('');
    };

    const startPreloader = (title, subtitle, steps, intervalMs = 1300) => {
        isOperationRunning = true;
        clearInterval(preloaderTimer);
        if (preloaderTitle) preloaderTitle.textContent = title;
        if (preloaderSubtitle) preloaderSubtitle.textContent = subtitle;
        let idx = 0;
        renderPreloaderSteps(steps, idx);
        if (preloaderBar) preloaderBar.style.width = `${Math.round((1 / (steps.length + 1)) * 100)}%`;
        preloaderOverlay?.classList.remove('hidden');

        preloaderTimer = setInterval(() => {
            if (idx < steps.length - 1) {
                idx += 1;
                renderPreloaderSteps(steps, idx);
                if (preloaderBar) preloaderBar.style.width = `${Math.min(92, Math.round(((idx + 1) / (steps.length + 1)) * 100))}%`;
            }
        }, intervalMs);
    };

    const finishPreloader = (steps, delayMs = 350) => {
        clearInterval(preloaderTimer);
        renderPreloaderSteps(steps, steps.length);
        if (preloaderBar) preloaderBar.style.width = '100%';
        setTimeout(() => {
            preloaderOverlay?.classList.add('hidden');
            isOperationRunning = false;
        }, delayMs);
    };

    const stopPreloaderImmediately = () => {
        clearInterval(preloaderTimer);
        preloaderOverlay?.classList.add('hidden');
        isOperationRunning = false;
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

    const notify = (icon, title, text = '') => {
        if (window.Swal) {
            window.Swal.fire({
                icon,
                title,
                text,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3500,
            });
        } else {
            alert(`${title}${text ? ': ' + text : ''}`);
        }
    };

    const resetPreview = () => {
        currentPreviewToken = null;
        previewCard?.classList.add('hidden');
        authorizeBox?.classList.add('hidden');
        applyResultBox?.classList.add('hidden');
    };

    const loadFileIntoEditor = (file) => {
        if (!file) return;
        selectedFile = file;
        if (filenameBadge) {
            filenameBadge.textContent = `${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
            filenameBadge.classList.remove('hidden');
        }
        const reader = new FileReader();
        reader.onload = (e) => {
            if (contentTextarea && typeof e.target?.result === 'string') {
                contentTextarea.value = e.target.result;
                resetPreview();
            }
        };
        reader.readAsText(file);
    };

    // Drag & Drop
    dropzone?.addEventListener('click', () => fileInput?.click());
    fileInput?.addEventListener('change', () => {
        if (fileInput.files?.[0]) loadFileIntoEditor(fileInput.files[0]);
    });

    ['dragenter', 'dragover'].forEach((evt) => {
        dropzone?.addEventListener(evt, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.add('drag-over');
        });
    });

    ['dragleave', 'drop'].forEach((evt) => {
        dropzone?.addEventListener(evt, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.remove('drag-over');
        });
    });

    dropzone?.addEventListener('drop', (e) => {
        const file = e.dataTransfer?.files?.[0];
        if (file) loadFileIntoEditor(file);
    });

    contentTextarea?.addEventListener('input', () => {
        selectedFile = null;
        if (currentPreviewToken) {
            currentPreviewToken = null;
            authorizeBox?.classList.add('hidden');
        }
    });

    btnCargarEjemplo?.addEventListener('click', () => {
        if (!contentTextarea || !exampleHidden) return;
        const ejemplo = exampleHidden.value || exampleHidden.textContent || '';
        if (!ejemplo.trim()) {
            notify('warning', 'No hay plantilla de ejemplo disponible');
            return;
        }
        contentTextarea.value = ejemplo;
        selectedFile = null;
        if (fileInput) fileInput.value = '';
        filenameBadge?.classList.add('hidden');
        resetPreview();
        contentTextarea.focus();
        contentTextarea.scrollIntoView({ behavior: 'smooth', block: 'center' });
        notify('success', 'Plantilla de ejemplo cargada', 'Puedes editarla o ejecutar la prueba de validación.');
    });

    btnLimpiar?.addEventListener('click', () => {
        if (contentTextarea) contentTextarea.value = '';
        selectedFile = null;
        if (fileInput) fileInput.value = '';
        filenameBadge?.classList.add('hidden');
        resetPreview();
    });

    btnCopiarPrompt?.addEventListener('click', async () => {
        const promptEl = document.getElementById('ai_prompt_text');
        if (!promptEl) return;
        try {
            await navigator.clipboard.writeText(promptEl.value);
            notify('success', 'Prompt copiado al portapapeles');
        } catch {
            promptEl.select();
            document.execCommand('copy');
            notify('success', 'Prompt copiado');
        }
    });

    const renderSummaryCards = (s) => {
        const items = [
            { label: 'Dependencias', total: s.dependencias_total ?? 0, sub: `${s.dependencias_nuevas ?? 0} nuevas`, icon: 'ki-bank', iconBg: '#dbeafe', iconFg: '#1d4ed8', target: 'preview_sec_dependencias' },
            { label: 'Áreas', total: s.areas_total ?? 0, sub: `${s.areas_nuevas ?? 0} nuevas`, icon: 'ki-abstract-26', iconBg: '#ccfbf1', iconFg: '#0f766e', target: 'preview_sec_areas' },
            { label: 'Puestos', total: s.puestos_total ?? 0, sub: `${s.puestos_nuevos ?? 0} nuevos`, icon: 'ki-briefcase', iconBg: '#e0e7ff', iconFg: '#4338ca', target: 'preview_sec_puestos' },
            { label: 'Roles', total: s.roles_total ?? 0, sub: `${s.roles_nuevos ?? 0} nuevos`, icon: 'ki-shield-tick', iconBg: '#ede9fe', iconFg: '#6d28d9', target: 'preview_sec_roles' },
            { label: 'Usuarios', total: s.usuarios_total ?? 0, sub: `${s.usuarios_nuevos ?? 0} nuevos`, icon: 'ki-users', iconBg: '#dcfce7', iconFg: '#15803d', target: 'preview_sec_usuarios' },
            { label: 'Asignaciones', total: s.asignaciones_total ?? 0, sub: 'vínculos', icon: 'ki-user-tick', iconBg: '#fef3c7', iconFg: '#b45309', target: 'preview_sec_asignaciones' },
        ];
        summaryGrid.innerHTML = items.map((it) => `
            <div class="kt-card flex-col justify-between gap-3 h-full min-w-0 bg-cover rtl:bg-[left_top_-1.7rem] bg-[right_top_-1.7rem] bg-no-repeat channel-stats-bg">
                <div class="flex items-center justify-between mt-3 px-3">
                    <span class="inline-flex items-center justify-center size-8 rounded-lg shrink-0" style="background-color: ${it.iconBg}; color: ${it.iconFg};">
                        <i class="ki-filled ${it.icon} text-base"></i>
                    </span>
                    <a href="#${it.target}" data-jump-target="${it.target}" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost" title="Ir a ${escapeHtml(it.label)}">
                        <i class="ki-filled ki-arrow-up-right text-sm"></i>
                    </a>
                </div>
                <div class="flex flex-col gap-0.5 pb-3 px-3">
                    <span class="text-xl font-semibold text-mono leading-tight">${escapeHtml(it.total)}</span>
                    <span class="text-[11px] font-medium text-secondary-foreground truncate" title="${escapeHtml(it.label)} (${escapeHtml(it.sub)})">${escapeHtml(it.label)}</span>
                </div>
            </div>
        `).join('');

        summaryGrid.querySelectorAll('a[data-jump-target]').forEach((link) => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const targetId = link.dataset.jumpTarget;
                const targetEl = targetId ? document.getElementById(targetId) : null;
                targetEl?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
    };

    const renderPreviewTables = (parsed) => {
        const sections = [];

        if (parsed.dependencias?.length) {
            sections.push(`
                <div id="preview_sec_dependencias">
                    <h4 class="text-xs font-semibold text-mono mb-2">Dependencias detectadas (${parsed.dependencias.length})</h4>
                    <div class="kt-scrollable-x-auto border border-border rounded-lg">
                        <table class="kt-table table-auto kt-table-border text-xs">
                            <thead>
                                <tr>
                                    <th class="p-2">Código</th>
                                    <th class="p-2">Siglas</th>
                                    <th class="p-2">Nombre</th>
                                    <th class="p-2">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${parsed.dependencias.map((d) => `
                                    <tr>
                                        <td class="p-2 font-mono">${escapeHtml(d.codigo)}</td>
                                        <td class="p-2">${escapeHtml(d.siglas || '—')}</td>
                                        <td class="p-2 font-medium">${escapeHtml(d.nombre)}</td>
                                        <td class="p-2"><span class="kt-badge kt-badge-sm ${d.existe ? 'kt-badge-warning' : 'kt-badge-success'}">${d.existe ? 'Actualizar' : 'Crear'}</span></td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `);
        }

        if (parsed.areas?.length) {
            sections.push(`
                <div id="preview_sec_areas">
                    <h4 class="text-xs font-semibold text-mono mb-2">Áreas detectadas (${parsed.areas.length})</h4>
                    <div class="kt-scrollable-x-auto border border-border rounded-lg">
                        <table class="kt-table table-auto kt-table-border text-xs">
                            <thead>
                                <tr>
                                    <th class="p-2">Código</th>
                                    <th class="p-2">Nombre</th>
                                    <th class="p-2">Dependencia</th>
                                    <th class="p-2">Padre</th>
                                    <th class="p-2">Nivel</th>
                                    <th class="p-2">Tipo</th>
                                    <th class="p-2">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${parsed.areas.map((a) => `
                                    <tr>
                                        <td class="p-2 font-mono">${escapeHtml(a.codigo)}</td>
                                        <td class="p-2 font-medium">${escapeHtml(a.nombre)}</td>
                                        <td class="p-2">${escapeHtml(a.dependencia_codigo)}</td>
                                        <td class="p-2 font-mono">${escapeHtml(a.area_padre_codigo || 'Raíz')}</td>
                                        <td class="p-2">N${escapeHtml(a.nivel_jerarquico)}</td>
                                        <td class="p-2">${escapeHtml(a.tipo_unidad_etiqueta || a.tipo_unidad_clave)}</td>
                                        <td class="p-2"><span class="kt-badge kt-badge-sm ${a.existe ? 'kt-badge-warning' : 'kt-badge-success'}">${a.existe ? 'Actualizar' : 'Crear'}</span></td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `);
        }

        if (parsed.puestos?.length) {
            sections.push(`
                <div id="preview_sec_puestos">
                    <h4 class="text-xs font-semibold text-mono mb-2">Puestos y cargos detectados (${parsed.puestos.length})</h4>
                    <div class="kt-scrollable-x-auto border border-border rounded-lg">
                        <table class="kt-table table-auto kt-table-border text-xs">
                            <thead>
                                <tr>
                                    <th class="p-2">Código</th>
                                    <th class="p-2">Nombre</th>
                                    <th class="p-2">Nivel</th>
                                    <th class="p-2">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${parsed.puestos.map((p) => `
                                    <tr>
                                        <td class="p-2 font-mono">${escapeHtml(p.codigo)}</td>
                                        <td class="p-2 font-medium">${escapeHtml(p.nombre)}</td>
                                        <td class="p-2">N${escapeHtml(p.nivel_sugerido)}</td>
                                        <td class="p-2"><span class="kt-badge kt-badge-sm ${p.existe ? 'kt-badge-warning' : 'kt-badge-success'}">${p.existe ? 'Actualizar' : 'Crear'}</span></td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `);
        }

        if (parsed.roles?.length) {
            sections.push(`
                <div id="preview_sec_roles">
                    <h4 class="text-xs font-semibold text-mono mb-2">Roles detectados (${parsed.roles.length})</h4>
                    <div class="kt-scrollable-x-auto border border-border rounded-lg">
                        <table class="kt-table table-auto kt-table-border text-xs">
                            <thead>
                                <tr>
                                    <th class="p-2">Rol</th>
                                    <th class="p-2">Descripción</th>
                                    <th class="p-2">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${parsed.roles.map((r) => `
                                    <tr>
                                        <td class="p-2 font-medium">${escapeHtml(r.nombre)}</td>
                                        <td class="p-2 text-secondary-foreground">${escapeHtml(r.descripcion || '—')}</td>
                                        <td class="p-2"><span class="kt-badge kt-badge-sm ${r.existe ? 'kt-badge-secondary' : 'kt-badge-success'}">${r.existe ? 'Existente' : 'Crear rol'}</span></td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `);
        }

        if (parsed.usuarios?.length) {
            sections.push(`
                <div id="preview_sec_usuarios">
                    <h4 class="text-xs font-semibold text-mono mb-2">Usuarios detectados (${parsed.usuarios.length})</h4>
                    <div class="kt-scrollable-x-auto border border-border rounded-lg">
                        <table class="kt-table table-auto kt-table-border text-xs">
                            <thead>
                                <tr>
                                    <th class="p-2">Usuario</th>
                                    <th class="p-2">Nombre</th>
                                    <th class="p-2">Correo</th>
                                    <th class="p-2">Rol</th>
                                    <th class="p-2">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${parsed.usuarios.map((u) => `
                                    <tr>
                                        <td class="p-2 font-mono">${escapeHtml(u.usuario)}</td>
                                        <td class="p-2">${escapeHtml(`${u.nombres} ${u.apellido_paterno} ${u.apellido_materno || ''}`.trim())}</td>
                                        <td class="p-2">${escapeHtml(u.correo)}</td>
                                        <td class="p-2"><span class="kt-badge kt-badge-outline kt-badge-primary kt-badge-sm">${escapeHtml(u.rol)}</span></td>
                                        <td class="p-2"><span class="kt-badge kt-badge-sm ${u.existe ? 'kt-badge-secondary' : 'kt-badge-success'}">${u.existe ? 'Reutilizar' : 'Dar de alta'}</span></td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `);
        }

        if (parsed.asignaciones?.length) {
            sections.push(`
                <div id="preview_sec_asignaciones">
                    <h4 class="text-xs font-semibold text-mono mb-2">Asignaciones detectadas (${parsed.asignaciones.length})</h4>
                    <div class="kt-scrollable-x-auto border border-border rounded-lg">
                        <table class="kt-table table-auto kt-table-border text-xs">
                            <thead>
                                <tr>
                                    <th class="p-2">Área</th>
                                    <th class="p-2">Usuario</th>
                                    <th class="p-2">Puesto</th>
                                    <th class="p-2">Rol</th>
                                    <th class="p-2">Inicio</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${parsed.asignaciones.map((as) => `
                                    <tr>
                                        <td class="p-2 font-mono">${escapeHtml(as.area_codigo)}</td>
                                        <td class="p-2">${escapeHtml(as.usuario_ref)}</td>
                                        <td class="p-2 font-mono">${escapeHtml(as.puesto_codigo)}</td>
                                        <td class="p-2"><span class="kt-badge kt-badge-sm ${as.es_titular ? 'kt-badge-primary' : 'kt-badge-secondary'}">${as.es_titular ? 'Titular' : 'Adscrito'}</span></td>
                                        <td class="p-2">${escapeHtml(as.fecha_inicio)}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `);
        }

        tablesWrapper.innerHTML = sections.join('');
    };

    // Paso 1: Validar (Dry-Run)
    btnValidar?.addEventListener('click', async () => {
        const text = contentTextarea?.value?.trim() || '';
        if (!text && !selectedFile) {
            notify('warning', 'Sube un archivo o pega código Mermaid primero');
            return;
        }

        btnValidar.disabled = true;
        applyResultBox?.classList.add('hidden');
        const validateSteps = [
            'Analizando sintaxis y estructura Mermaid...',
            'Verificando dependencias, áreas, saltos de nivel y ciclos...',
            'Validando catálogo TIPO_UNIDAD, puestos, roles y usuarios...',
            'Generando informe previo (sin modificar la base de datos)...',
        ];
        startPreloader('Ejecutando prueba de validación', 'No se modificará ningún dato en la base de datos.', validateSteps, 550);

        try {
            const formData = new FormData();
            if (selectedFile && !text) {
                formData.append('archivo', selectedFile);
            } else {
                formData.append('contenido', text);
            }

            const resp = await fetch(cfg.validarUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': cfg.csrf,
                    Accept: 'application/json',
                },
                body: formData,
            });
            const json = await resp.json();

            if (!resp.ok) {
                stopPreloaderImmediately();
                notify('error', 'No se pudo validar', json.message || '');
                return;
            }

            finishPreloader(validateSteps, 250);

            previewCard?.classList.remove('hidden');
            renderSummaryCards(json.summary || {});
            renderPreviewTables(json.parsed || {});

            if (json.errors?.length) {
                errorsBox?.classList.remove('hidden');
                errorsList.innerHTML = json.errors.map((e) => `
                    <li class="mb-1.5">
                        <div><strong>Línea ${escapeHtml(e.line)}:</strong> ${escapeHtml(e.message)}</div>
                        ${e.solution ? `<div class="text-[11px] opacity-90 mt-0.5"><strong>Cómo solventarlo:</strong> ${escapeHtml(e.solution)}</div>` : ''}
                    </li>
                `).join('');
            } else {
                errorsBox?.classList.add('hidden');
            }

            if (json.warnings?.length) {
                warningsBox?.classList.remove('hidden');
                warningsList.innerHTML = json.warnings.map((w) => `
                    <li class="mb-1.5">
                        <div><strong>Línea ${escapeHtml(w.line)}:</strong> ${escapeHtml(w.message)}</div>
                        ${w.solution ? `<div class="text-[11px] opacity-90 mt-0.5"><strong>Acción / recomendación:</strong> ${escapeHtml(w.solution)}</div>` : ''}
                    </li>
                `).join('');
            } else {
                warningsBox?.classList.add('hidden');
            }

            if (json.valid) {
                currentPreviewToken = json.preview_token;
                statusBadge.className = 'kt-badge kt-badge-success kt-badge-sm';
                statusBadge.textContent = 'Prueba exitosa · Lista para autorizar';
                authorizeBox?.classList.remove('hidden');
                if (applyPasswordWrap) {
                    applyPasswordWrap.classList.toggle('hidden', !json.requiere_password);
                }
                notify('success', 'Prueba válida', 'Revisa el resumen y autoriza para aplicar al borrador.');
            } else {
                currentPreviewToken = null;
                statusBadge.className = 'kt-badge kt-badge-destructive kt-badge-sm';
                statusBadge.textContent = `${json.errors?.length || 0} error(es) encontrado(s)`;
                authorizeBox?.classList.add('hidden');
                notify('error', 'Se encontraron errores en el archivo Mermaid');
            }

            previewCard?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (err) {
            stopPreloaderImmediately();
            notify('error', 'Error de red', err.message || '');
        } finally {
            btnValidar.disabled = false;
        }
    });

    // Paso 2: Autorizar y aplicar en borrador
    btnAutorizar?.addEventListener('click', async () => {
        if (!currentPreviewToken) {
            notify('warning', 'Ejecuta primero la prueba de validación');
            return;
        }

        btnAutorizar.disabled = true;
        const applySteps = [
            'Verificando autorización y preparando transacción segura...',
            'Registrando dependencias y catálogo de puestos...',
            'Verificando y creando roles del sistema...',
            'Dando de alta usuarios y cifrando credenciales iniciales...',
            'Construyendo áreas, jerarquía y asignaciones en el borrador...',
            'Registrando bitácora de auditoría y cerrando transacción...',
        ];
        startPreloader('Aplicando importación al borrador', 'No cierres ni recargues la página mientras se procesan los registros.', applySteps, 1500);

        try {
            const formData = new FormData();
            formData.append('preview_token', currentPreviewToken);
            if (applyPasswordInput && applyPasswordInput.value) {
                formData.append('password', applyPasswordInput.value);
            }

            const resp = await fetch(cfg.aplicarUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': cfg.csrf,
                    Accept: 'application/json',
                },
                body: formData,
            });
            const json = await resp.json();

            if (!resp.ok) {
                stopPreloaderImmediately();
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'No se pudo aplicar la importación');
                notify('error', 'Aplicación rechazada', firstErr);
                return;
            }

            finishPreloader(applySteps, 350);
            currentPreviewToken = null;
            authorizeBox?.classList.add('hidden');
            if (applyPasswordInput) applyPasswordInput.value = '';

            const titleEl = document.getElementById('apply_result_title');
            const detailsEl = document.getElementById('apply_result_details');
            const linkEl = document.getElementById('apply_result_link');

            if (titleEl) titleEl.textContent = json.message || 'Importación aplicada correctamente.';
            if (detailsEl) {
                const creados = Array.isArray(json.usuarios_creados) ? json.usuarios_creados : [];
                detailsEl.innerHTML = creados.length > 0
                    ? `Se dieron de alta <strong>${creados.length}</strong> usuario(s) nuevos con cambio de contraseña obligatorio al iniciar sesión: `
                      + creados.map((u) => `<code>${escapeHtml(u.correo)}</code> (${escapeHtml(u.rol)})`).join(', ')
                    : 'Todos los registros se aplicaron correctamente al borrador.';
            }
            if (linkEl && json.diagram_url) linkEl.href = json.diagram_url;
            applyResultBox?.classList.remove('hidden');

            notify('success', json.message || 'Importación aplicada en borrador');
        } catch (err) {
            stopPreloaderImmediately();
            notify('error', 'Error al aplicar', err.message || '');
        } finally {
            btnAutorizar.disabled = false;
        }
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initOrganigramaImportacion);
} else {
    initOrganigramaImportacion();
}
