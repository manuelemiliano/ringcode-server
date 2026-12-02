/**
 * Motor de Tablas y DataTables Adaptativas (Móvil con botón + / −)
 * Basado en docs/datatables-adaptativas.md.
 *
 * Compatible con KTDataTable (AJAX / búsqueda / orden / paginación) y tablas HTML estáticas.
 * Usa MutationObserver sobre tbody/tfoot para reconstruir automáticamente las filas adaptativas
 * cada vez que KTDataTable redibuja el DOM, preservando los listeners de los nodos originales.
 */
(function () {
    'use strict';

    const VALID_ROLES = new Set(['principal', 'subtitulo', 'detalle', 'acciones']);

    function extractHeaderMeta(table) {
        const ths = Array.from(table.querySelectorAll('thead > tr:first-child > th'));
        if (!ths.length) {
            return [];
        }

        const cols = ths.map((th, index) => {
            const rawRole = (th.getAttribute('data-adaptive-mobile') || '').trim().toLowerCase();
            const colKey = (th.getAttribute('data-kt-datatable-column') || '').trim().toLowerCase();
            let role = VALID_ROLES.has(rawRole) ? rawRole : '';

            if (!role) {
                if (colKey === 'actions' || colKey === 'acciones') {
                    role = 'acciones';
                } else {
                    role = 'detalle';
                }
            }

            const labelEl = th.querySelector('.kt-table-col-label');
            const title = (
                th.getAttribute('data-adaptive-title') ||
                (labelEl ? labelEl.textContent : th.textContent) ||
                ''
            ).replace(/\s+/g, ' ').trim();

            return { index, role, title, th };
        });

        // Garantiza al menos una columna principal
        if (!cols.some((c) => c.role === 'principal')) {
            cols[0].role = 'principal';
        }

        // Asegura que los <th> tengan el atributo data-adaptive-mobile normalizado para el CSS
        cols.forEach((c) => {
            if (!c.th.getAttribute('data-adaptive-mobile')) {
                c.th.setAttribute('data-adaptive-mobile', c.role);
            }
        });

        return cols;
    }

    function hasVisibleContent(cell) {
        if (!cell) {
            return false;
        }
        const text = (cell.textContent || '').replace(/\s+/g, ' ').trim();
        if (text !== '') {
            return true;
        }
        return Boolean(cell.querySelector('img, svg, button, a, input, select, .kt-badge, .kt-progress'));
    }

    function prepareAdaptiveTable(container) {
        if (!container || container.getAttribute('data-adaptive-table-ready') === 'true') {
            return;
        }

        const table = container.querySelector('table');
        if (!table) {
            return;
        }

        const cols = extractHeaderMeta(table);
        if (!cols.length) {
            return;
        }

        container.setAttribute('data-adaptive-table-ready', 'true');

        const visibleOnMobileCount = cols.filter((c) => c.role === 'principal' || c.role === 'acciones').length || 1;
        const principalCol = cols.find((c) => c.role === 'principal') || cols[0];
        const subtitleCols = cols.filter((c) => c.role === 'subtitulo');
        const detailCols = cols.filter((c) => c.role === 'detalle');

        let isDecorating = false;
        let scheduled = false;

        const decorateSection = (sectionEl, isTfoot) => {
            if (!sectionEl) {
                return;
            }

            // Elimina filas de detalle huérfanas (si KTDataTable reemplazó las filas padre)
            Array.from(sectionEl.children).forEach((child) => {
                if (child.tagName === 'TR' && child.classList.contains('framedev-fila-detalle')) {
                    const prev = child.previousElementSibling;
                    if (!prev || prev.getAttribute('data-adaptive-decorated') !== 'true') {
                        child.remove();
                    }
                }
            });

            const rows = Array.from(sectionEl.children).filter(
                (el) => el.tagName === 'TR' && !el.classList.contains('framedev-fila-detalle')
            );

            rows.forEach((tr) => {
                if (tr.getAttribute('data-adaptive-decorated') === 'true') {
                    return;
                }

                // Ignorar filas de estado vacío o mensajes con colspan (ej. <td colspan="6">)
                if (tr.cells.length < cols.length) {
                    return;
                }

                const cells = Array.from(tr.cells);
                cols.forEach((col) => {
                    const cell = cells[col.index];
                    if (cell) {
                        cell.classList.add('framedev-col-' + col.role);
                    }
                });

                const detailItems = [];
                detailCols.forEach((col) => {
                    const cell = cells[col.index];
                    if (!cell) {
                        return;
                    }
                    if (isTfoot && !hasVisibleContent(cell)) {
                        return;
                    }
                    detailItems.push({
                        title: col.title,
                        html: cell.innerHTML,
                    });
                });

                const principalCell = cells[principalCol.index];
                if (principalCell) {
                    const wrap = document.createElement('div');
                    wrap.className = 'framedev-celda-principal-wrap';

                    if (detailItems.length > 0) {
                        const toggleBtn = document.createElement('button');
                        toggleBtn.type = 'button';
                        toggleBtn.className = 'framedev-toggle-detalle';
                        toggleBtn.setAttribute('aria-expanded', 'false');
                        toggleBtn.setAttribute('aria-label', 'Mostrar detalles');
                        toggleBtn.textContent = '+';
                        wrap.appendChild(toggleBtn);
                    }

                    const body = document.createElement('div');
                    body.className = 'framedev-celda-principal-body';

                    const mainContent = document.createElement('div');
                    mainContent.className = 'framedev-celda-principal-contenido';
                    while (principalCell.firstChild) {
                        mainContent.appendChild(principalCell.firstChild);
                    }
                    body.appendChild(mainContent);

                    subtitleCols.forEach((col) => {
                        const subCell = cells[col.index];
                        if (!subCell || !hasVisibleContent(subCell)) {
                            return;
                        }
                        const subEl = document.createElement('div');
                        subEl.className = 'framedev-movil-subtitulo';
                        subEl.innerHTML = subCell.innerHTML;
                        body.appendChild(subEl);
                    });

                    wrap.appendChild(body);
                    principalCell.appendChild(wrap);
                }

                if (detailItems.length > 0) {
                    const detailRow = document.createElement('tr');
                    detailRow.className = 'framedev-fila-detalle';
                    detailRow.hidden = true;

                    const detailTd = document.createElement('td');
                    detailTd.colSpan = visibleOnMobileCount;

                    const dl = document.createElement('dl');
                    dl.className = 'framedev-detalle-lista';

                    detailItems.forEach((item) => {
                        const itemWrap = document.createElement('div');
                        itemWrap.className = 'framedev-detalle-item';

                        const dt = document.createElement('dt');
                        dt.textContent = item.title;

                        const dd = document.createElement('dd');
                        dd.innerHTML = item.html;

                        itemWrap.appendChild(dt);
                        itemWrap.appendChild(dd);
                        dl.appendChild(itemWrap);
                    });

                    detailTd.appendChild(dl);
                    detailRow.appendChild(detailTd);
                    tr.insertAdjacentElement('afterend', detailRow);
                }

                tr.setAttribute('data-adaptive-decorated', 'true');
            });
        };

        const decorateAll = () => {
            if (isDecorating) {
                return;
            }
            isDecorating = true;
            try {
                decorateSection(table.tBodies[0] || null, false);
                decorateSection(table.tFoot || null, true);
            } finally {
                isDecorating = false;
            }
        };

        const scheduleDecorate = () => {
            if (scheduled) {
                return;
            }
            scheduled = true;
            window.requestAnimationFrame(() => {
                scheduled = false;
                decorateAll();
            });
        };

        // Delegación única para el botón + / −
        container.addEventListener('click', (event) => {
            const btn = event.target.closest('.framedev-toggle-detalle');
            if (!btn || !container.contains(btn)) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();

            const parentRow = btn.closest('tr');
            if (!parentRow) {
                return;
            }
            const detailRow = parentRow.nextElementSibling;
            if (!detailRow || !detailRow.classList.contains('framedev-fila-detalle')) {
                return;
            }

            const willOpen = detailRow.hidden;
            detailRow.hidden = !willOpen;
            parentRow.classList.toggle('framedev-fila-abierta', willOpen);
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            btn.setAttribute('aria-label', willOpen ? 'Ocultar detalles' : 'Mostrar detalles');
            btn.textContent = willOpen ? '−' : '+';
        });

        // Observa cambios en toda la tabla (KTDataTable reemplaza <tbody> completo en cada _updateTable)
        // y escucha también el evento nativo "drew" de KTDataTable.
        const observer = new MutationObserver(() => {
            if (!isDecorating) {
                scheduleDecorate();
            }
        });

        observer.observe(table, { childList: true, subtree: true });
        container.addEventListener('drew', scheduleDecorate);

        // Decoración inicial (cubre tablas HTML estáticas o KTDataTable ya pobladas)
        decorateAll();
    }

    function initAll() {
        document.querySelectorAll('[data-adaptive-table="true"]').forEach(prepareAdaptiveTable);
    }

    window.FramedevAdaptiveTables = {
        prepare: prepareAdaptiveTable,
        initAll: initAll,
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
