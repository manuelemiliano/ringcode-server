import * as d3 from 'd3';
import { OrgChart } from 'd3-org-chart';

/**
 * Módulo de Organigrama (100% local con d3-org-chart + d3 v7 + d3-flextree v2).
 * Soporta:
 * - Saltos de nivel jerárquico mediante nodos espaciadores virtuales con conector continuo.
 * - Unidades Staff / Asesoría con estilo y conector discontinuo.
 * - Pantalla completa con controles y modales operativos + chart.fit() automático.
 * - Búsqueda con resaltado en vivo, orientación, modo compacto/extendido, zoom, ajustar, expandir/colapsar, SVG y PNG.
 * - Alta (+ Sub) y edición directa desde las tarjetas del organigrama.
 */
const initOrganigramaDiagram = () => {
    const configEl = document.getElementById('organigrama-config');
    if (!configEl) return;

    const cfg = {
        treeUrl: configEl.dataset.treeUrl || '',
        exportMdUrl: configEl.dataset.exportMdUrl || '',
        saveNodeUrl: configEl.dataset.saveNodeUrl || '',
        destroyNodeUrl: configEl.dataset.destroyNodeUrl || '',
        emitUrl: configEl.dataset.emitUrl || '',
        createDraftUrl: configEl.dataset.createDraftUrl || '',
        csrfToken: configEl.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        canEdit: configEl.dataset.canEdit === '1',
        canEmit: configEl.dataset.canEmit === '1',
        requierePassword: configEl.dataset.requierePassword === '1',
        initialVersionId: configEl.dataset.versionId || '',
        borradorId: configEl.dataset.borradorId || '',
        borradorVersion: configEl.dataset.borradorVersion || '',
    };

    const stageEl = document.getElementById('organigrama_stage');
    const chartContainer = document.getElementById('organigrama_chart');
    const emptyStateEl = document.getElementById('organigrama_empty');
    const versionSelect = document.getElementById('org_version_select');
    const depSelect = document.getElementById('org_dependencia_select');
    const layoutSelect = document.getElementById('org_layout_select');
    const searchInput = document.getElementById('org_search_input');
    const versionBadgeEl = document.getElementById('org_version_badge');
    const actaLinkEl = document.getElementById('org_acta_link');
    const btnEmitir = document.getElementById('btn_org_emitir');
    const btnCargarBorrador = document.getElementById('btn_org_cargar_borrador');
    const btnCargarBorradorLabel = document.getElementById('btn_org_cargar_borrador_label');
    const btnNuevoNodo = document.getElementById('btn_org_nuevo_nodo');
    const btnFullscreen = document.getElementById('btn_org_fullscreen');
    const btnCompact = document.getElementById('btn_org_compact');
    const btnDepFrames = document.getElementById('btn_org_dep_frames');
    const depLegendEl = document.getElementById('org_dep_legend');
    const scopeSwitchEl = document.getElementById('org_scope_switch');
    const scopeCountBadgeEl = document.getElementById('org_scope_count_badge');
    const scopeFooterLabelEl = document.getElementById('org_scope_footer_label');
    const btnEmptyVerCompleto = document.getElementById('btn_org_empty_ver_completo');

    let chart = null;
    let rawNodes = [];
    let currentVersion = null;
    let isCompact = false;
    let showDepFrames = true;
    let currentLayout = 'top';
    let currentScope = 'mi_estructura';
    let areasPropiasSet = new Set();

    const PASTEL_PALETTE_LIGHT = [
        { fill: 'rgba(224, 242, 254, 0.50)', cardBg: '#f4faff', stroke: '#7dd3fc', pillBg: '#e0f2fe', pillBorder: '#7dd3fc', pillText: '#0369a1' }, // Sky
        { fill: 'rgba(209, 250, 229, 0.50)', cardBg: '#f2fdf7', stroke: '#6ee7b7', pillBg: '#d1fae5', pillBorder: '#6ee7b7', pillText: '#047857' }, // Emerald
        { fill: 'rgba(237, 233, 254, 0.50)', cardBg: '#f7f5ff', stroke: '#c4b5fd', pillBg: '#ede9fe', pillBorder: '#c4b5fd', pillText: '#6d28d9' }, // Violet
        { fill: 'rgba(254, 243, 199, 0.50)', cardBg: '#fffdf2', stroke: '#fcd34d', pillBg: '#fef3c7', pillBorder: '#fcd34d', pillText: '#b45309' }, // Amber
        { fill: 'rgba(255, 228, 230, 0.50)', cardBg: '#fff5f6', stroke: '#fda4af', pillBg: '#ffe4e6', pillBorder: '#fda4af', pillText: '#be123c' }, // Rose
        { fill: 'rgba(204, 251, 241, 0.50)', cardBg: '#f2fdfa', stroke: '#5eead4', pillBg: '#ccfbf1', pillBorder: '#5eead4', pillText: '#0f766e' }, // Teal
        { fill: 'rgba(224, 231, 255, 0.50)', cardBg: '#f5f7ff', stroke: '#a5b4fc', pillBg: '#e0e7ff', pillBorder: '#a5b4fc', pillText: '#4338ca' }, // Indigo
        { fill: 'rgba(255, 237, 213, 0.50)', cardBg: '#fff9f2', stroke: '#fdba74', pillBg: '#ffedd5', pillBorder: '#fdba74', pillText: '#c2410c' }, // Peach
    ];

    const PASTEL_PALETTE_DARK = [
        { fill: 'rgba(14, 165, 233, 0.12)', cardBg: '#162230', stroke: 'rgba(56, 189, 248, 0.48)', pillBg: '#0c4a6e', pillBorder: '#38bdf8', pillText: '#bae6fd' },
        { fill: 'rgba(16, 185, 129, 0.12)', cardBg: '#152522', stroke: 'rgba(52, 211, 153, 0.48)', pillBg: '#064e3b', pillBorder: '#34d399', pillText: '#a7f3d0' },
        { fill: 'rgba(139, 92, 246, 0.12)', cardBg: '#1f1b2e', stroke: 'rgba(167, 139, 250, 0.48)', pillBg: '#4c1d95', pillBorder: '#a78bfa', pillText: '#ddd6fe' },
        { fill: 'rgba(245, 158, 11, 0.12)', cardBg: '#262116', stroke: 'rgba(251, 191, 36, 0.48)', pillBg: '#78350f', pillBorder: '#fbbf24', pillText: '#fde68a' },
        { fill: 'rgba(244, 63, 94, 0.12)', cardBg: '#281920', stroke: 'rgba(251, 113, 133, 0.48)', pillBg: '#881337', pillBorder: '#fb7185', pillText: '#fecdd3' },
        { fill: 'rgba(20, 184, 166, 0.12)', cardBg: '#152526', stroke: 'rgba(45, 212, 191, 0.48)', pillBg: '#134e4a', pillBorder: '#2dd4bf', pillText: '#99f6e4' },
        { fill: 'rgba(99, 102, 241, 0.12)', cardBg: '#1b1e30', stroke: 'rgba(129, 140, 248, 0.48)', pillBg: '#312e81', pillBorder: '#818cf8', pillText: '#c7d2fe' },
        { fill: 'rgba(249, 115, 22, 0.12)', cardBg: '#281e17', stroke: 'rgba(251, 146, 60, 0.48)', pillBg: '#7c2d12', pillBorder: '#fb923c', pillText: '#fed7aa' },
    ];

    const isDarkMode = () => document.documentElement.classList.contains('dark')
        || document.documentElement.getAttribute('data-kt-theme-mode') === 'dark';

    const buildDependencyColorMap = (nodes) => {
        const palette = isDarkMode() ? PASTEL_PALETTE_DARK : PASTEL_PALETTE_LIGHT;
        const depMeta = new Map();
        (nodes || []).forEach((n) => {
            if (!n.dependencia_id) return;
            const key = String(n.dependencia_id);
            if (!depMeta.has(key)) {
                depMeta.set(key, {
                    id: Number(n.dependencia_id),
                    nombre: n.dependencia_nombre || `Dependencia ${key}`,
                    siglas: n.dependencia_siglas || '',
                });
            }
        });
        const sortedDepKeys = Array.from(depMeta.keys()).sort((a, b) => Number(a) - Number(b));
        const depColorMap = new Map(sortedDepKeys.map((k, idx) => [k, palette[idx % palette.length]]));
        return { depMeta, sortedDepKeys, depColorMap };
    };

    const getNodeBounds = (d, layout) => {
        const w = Number(d.width || 0);
        const h = Number(d.height || 0);
        const x = Number(d.x || 0);
        const y = Number(d.y || 0);

        if (layout === 'left') {
            return { left: x, right: x + w, top: y - h / 2, bottom: y + h / 2 };
        }
        if (layout === 'right') {
            return { left: x - w, right: x, top: y - h / 2, bottom: y + h / 2 };
        }
        if (layout === 'bottom') {
            return { left: x - w / 2, right: x + w / 2, top: y - h, bottom: y };
        }
        return { left: x - w / 2, right: x + w / 2, top: y, bottom: y + h };
    };

    const getRealParent = (d) => {
        let p = d.parent;
        while (p && p.data && p.data._spacer) {
            p = p.parent;
        }
        return p && p.data && !p.data._virtual ? p : null;
    };

    const computeBoundsForGroup = (items) => {
        let minX = Infinity;
        let minY = Infinity;
        let maxX = -Infinity;
        let maxY = -Infinity;
        items.forEach((it) => {
            minX = Math.min(minX, it.bounds.left);
            minY = Math.min(minY, it.bounds.top);
            maxX = Math.max(maxX, it.bounds.right);
            maxY = Math.max(maxY, it.bounds.bottom);
        });
        return { minX, minY, maxX, maxY };
    };

    const boxesOverlap = (a, b, margin = 8) => (
        a.minX - margin < b.right
        && a.maxX + margin > b.left
        && a.minY - margin < b.bottom
        && a.maxY + margin > b.top
    );

    const drawDependencyFrames = () => {
        if (!chart || !chartContainer) return;

        const svg = d3.select(chartContainer).select('svg.svg-chart-container');
        const chartGroup = svg.select('g.chart');
        if (chartGroup.empty()) return;

        chartGroup.select('g.org-dep-frames').remove();

        const { depMeta, sortedDepKeys, depColorMap } = buildDependencyColorMap(rawNodes);

        // Leyenda inferior de dependencias
        if (depLegendEl) {
            if (sortedDepKeys.length > 0) {
                depLegendEl.innerHTML = sortedDepKeys
                    .map((k) => {
                        const meta = depMeta.get(k);
                        const color = depColorMap.get(k);
                        const label = meta.siglas ? `${meta.siglas} · ${meta.nombre}` : meta.nombre;
                        return `<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-medium" style="background:${color.pillBg};border:1px solid ${color.pillBorder};color:${color.pillText};">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background:${color.stroke};"></span>
                            ${escapeHtml(label)}
                        </span>`;
                    })
                    .join('');
            } else {
                depLegendEl.innerHTML = '';
            }
        }

        if (!showDepFrames) return;

        const state = typeof chart.getChartState === 'function' ? chart.getChartState() : null;
        const root = state?.root;
        if (!root || typeof root.descendants !== 'function') return;

        const visibleNodes = root.descendants().filter(
            (d) => d.data && !d.data._virtual && !d.data._spacer && d.data.dependencia_id
        );
        if (visibleNodes.length === 0) return;

        // Precomputar bounds y relaciones padre->hijos dentro de la misma dependencia
        const wrappedById = new Map();
        const wrappedList = visibleNodes.map((d) => {
            const w = {
                node: d,
                id: String(d.data.id),
                depKey: String(d.data.dependencia_id),
                bounds: getNodeBounds(d, currentLayout),
                sameDepParentId: null,
                sameDepChildren: [],
            };
            wrappedById.set(w.id, w);
            return w;
        });

        wrappedList.forEach((w) => {
            const rp = getRealParent(w.node);
            if (rp) {
                const parentWrap = wrappedById.get(String(rp.data.id));
                if (parentWrap && parentWrap.depKey === w.depKey) {
                    w.sameDepParentId = parentWrap.id;
                    parentWrap.sameDepChildren.push(w);
                }
            }
        });

        const collectSubtree = (rootWrap) => {
            const out = [];
            const stack = [rootWrap];
            while (stack.length > 0) {
                const cur = stack.pop();
                out.push(cur);
                cur.sameDepChildren.forEach((ch) => stack.push(ch));
            }
            return out;
        };

        // Divide cualquier bloque cuyo rectángulo envolvente invada nodos de otra dependencia
        const finalBoxes = [];
        const splitIfOverlapping = (rootWrap) => {
            const members = collectSubtree(rootWrap);
            const rect = computeBoundsForGroup(members);
            const hasForeignOverlap = wrappedList.some(
                (other) => other.depKey !== rootWrap.depKey && boxesOverlap(rect, other.bounds, 10)
            );

            if (!hasForeignOverlap || members.length === 1) {
                finalBoxes.push({
                    key: rootWrap.depKey,
                    ...rect,
                    count: members.length,
                });
                return;
            }

            // Separar la raíz del bloque y evaluar cada subárbol hijo de forma independiente
            finalBoxes.push({
                key: rootWrap.depKey,
                ...computeBoundsForGroup([rootWrap]),
                count: 1,
            });
            rootWrap.sameDepChildren.forEach((childWrap) => {
                splitIfOverlapping(childWrap);
            });
        };

        // Iniciar desde cada raíz de componente conectado (nodos cuyo padre real es de otra dependencia o raíz)
        wrappedList
            .filter((w) => w.sameDepParentId === null)
            .forEach((compRoot) => splitIfOverlapping(compRoot));

        const orderedBoxes = finalBoxes.sort(
            (a, b) => (b.maxX - b.minX) * (b.maxY - b.minY) - (a.maxX - a.minX) * (a.maxY - a.minY)
        );

        const framesLayer = chartGroup
            .insert('g', ':first-child')
            .attr('class', 'org-dep-frames')
            .style('pointer-events', 'none');

        const padX = 20;
        const padTop = 38;
        const padBottom = 18;

        orderedBoxes.forEach((box) => {
            const meta = depMeta.get(box.key) || { nombre: `Dependencia ${box.key}`, siglas: '' };
            const color = depColorMap.get(box.key);
            if (!color) return;

            const x = box.minX - padX;
            const y = box.minY - padTop;
            const width = Math.max(120, box.maxX - box.minX + padX * 2);
            const height = Math.max(90, box.maxY - box.minY + padTop + padBottom);

            const group = framesLayer.append('g').attr('data-dependencia-id', box.key);

            group
                .append('rect')
                .attr('x', x)
                .attr('y', y)
                .attr('width', width)
                .attr('height', height)
                .attr('rx', 16)
                .attr('ry', 16)
                .attr('fill', color.fill)
                .attr('stroke', color.stroke)
                .attr('stroke-width', 1.75);

            const rawLabel = meta.siglas ? `${meta.siglas} · ${meta.nombre}` : meta.nombre;
            const maxChars = Math.max(16, Math.floor((width - 36) / 7.1));
            const displayLabel = rawLabel.length > maxChars ? `${rawLabel.slice(0, maxChars - 1)}…` : rawLabel;
            const pillWidth = Math.min(width - 20, Math.max(84, displayLabel.length * 7.0 + 20));

            group
                .append('rect')
                .attr('x', x + 10)
                .attr('y', y + 8)
                .attr('width', pillWidth)
                .attr('height', 22)
                .attr('rx', 7)
                .attr('ry', 7)
                .attr('fill', color.pillBg)
                .attr('stroke', color.pillBorder)
                .attr('stroke-width', 1);

            group
                .append('text')
                .attr('x', x + 19)
                .attr('y', y + 23)
                .attr('fill', color.pillText)
                .attr('font-family', 'Inter, sans-serif')
                .attr('font-size', '11px')
                .attr('font-weight', '700')
                .text(displayLabel);
        });
    };

    const scheduleDrawDependencyFrames = () => {
        requestAnimationFrame(() => {
            drawDependencyFrames();
        });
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

    const notify = (type, title, text = '') => {
        if (window.Swal) {
            window.Swal.fire({
                icon: type,
                title,
                text,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3500,
                target: document.fullscreenElement || document.body,
            });
        } else {
            alert(`${title}${text ? ': ' + text : ''}`);
        }
    };

    const openKtModal = (modalId) => {
        const modalEl = document.getElementById(modalId);
        if (!modalEl) return;
        if (window.KTModal && typeof window.KTModal.getOrCreateInstance === 'function') {
            const instance = window.KTModal.getOrCreateInstance(modalEl);
            instance.show();
        } else {
            modalEl.classList.add('open');
            modalEl.style.display = 'flex';
        }
    };

    const closeKtModal = (modalId) => {
        const modalEl = document.getElementById(modalId);
        if (!modalEl) return;
        if (window.KTModal && typeof window.KTModal.getOrCreateInstance === 'function') {
            const instance = window.KTModal.getOrCreateInstance(modalEl);
            instance.hide();
        } else {
            modalEl.classList.remove('open');
            modalEl.style.display = 'none';
        }
    };

    /**
     * Transforma los nodos reales de la BD para d3-org-chart:
     * 1. Si hay múltiples raíces, crea una raíz virtual general.
     * 2. Si un hijo tiene salto de nivel (ej. padre Nivel 1 → hijo Nivel 3), inserta nodos espaciadores
     *    transparentes en los niveles intermedios para alinear visualmente por nivel manteniendo area_padre_id intacto en BD.
     */
    const buildChartData = (nodes) => {
        if (!Array.isArray(nodes) || nodes.length === 0) return [];

        const cloned = nodes.map((n) => ({
            ...n,
            id: String(n.area_id),
            parentId: n.area_padre_id ? String(n.area_padre_id) : null,
            _virtual: false,
            _spacer: false,
        }));

        const byId = new Map(cloned.map((n) => [n.id, n]));
        const roots = cloned.filter((n) => !n.parentId || !byId.has(n.parentId));

        const result = [];

        if (roots.length > 1) {
            result.push({
                id: '__virtual_root__',
                parentId: null,
                _virtual: true,
                _spacer: false,
                nombre: 'Estructura Organizacional',
                siglas: 'ORG',
                nivel_jerarquico: 0,
                es_staff: false,
            });
            roots.forEach((r) => {
                r.parentId = '__virtual_root__';
            });
        } else if (roots.length === 1) {
            roots[0].parentId = null;
        }

        cloned.forEach((node) => {
            const parent = node.parentId ? byId.get(node.parentId) : null;
            if (parent && Number(node.nivel_jerarquico) - Number(parent.nivel_jerarquico) > 1) {
                const startLvl = Number(parent.nivel_jerarquico) + 1;
                const endLvl = Number(node.nivel_jerarquico) - 1;
                let prevParentId = parent.id;

                for (let lvl = startLvl; lvl <= endLvl; lvl += 1) {
                    const spacerId = `__spacer_${parent.id}_${node.id}_lvl_${lvl}`;
                    result.push({
                        id: spacerId,
                        parentId: prevParentId,
                        _virtual: true,
                        _spacer: true,
                        nivel_jerarquico: lvl,
                        es_staff: Boolean(node.es_staff),
                        nombre: '',
                    });
                    prevParentId = spacerId;
                }

                result.push({
                    ...node,
                    parentId: prevParentId,
                });
            } else {
                result.push(node);
            }
        });

        return result;
    };

    const levelAccent = (nivel, esStaff) => {
        if (esStaff) return '#d97706'; // Amber para Staff/Asesoría
        const palette = ['#2563eb', '#0284c7', '#0d9488', '#4f46e5', '#7c3aed', '#059669'];
        return palette[(Math.max(1, Number(nivel || 1)) - 1) % palette.length];
    };

    const renderChart = (nodes) => {
        const data = buildChartData(nodes);

        if (data.length === 0) {
            chartContainer.innerHTML = '';
            if (depLegendEl) depLegendEl.innerHTML = '';
            emptyStateEl?.classList.remove('hidden');
            return;
        }

        emptyStateEl?.classList.add('hidden');
        chartContainer.innerHTML = '';

        const isDark = isDarkMode();
        const { depColorMap } = buildDependencyColorMap(nodes);

        const cardBg = isDark ? '#181c25' : '#ffffff';
        const cardBorder = isDark ? '#2b3240' : '#e2e8f0';
        const textPrimary = isDark ? '#f1f5f9' : '#0f172a';
        const textSecondary = isDark ? '#94a3b8' : '#475569';
        const badgeBg = isDark ? '#262f40' : '#f1f5f9';

        const rect = chartContainer.getBoundingClientRect();
        const svgW = Math.max(320, Math.floor(rect.width || chartContainer.clientWidth || 900));
        const svgH = Math.max(400, Math.floor(rect.height || chartContainer.clientHeight || 560));

        chart = new OrgChart()
            .container('#organigrama_chart')
            .svgWidth(svgW)
            .svgHeight(svgH)
            .data(data)
            .layout(currentLayout)
            .compact(isCompact)
            .nodeWidth((d) => {
                if (d.data._spacer) return 40;
                if (d.data._virtual) return 240;
                return isCompact ? 240 : 285;
            })
            .nodeHeight((d) => {
                if (d.data._spacer) return isCompact ? 110 : 148;
                if (d.data._virtual) return 64;
                return isCompact ? 115 : 158;
            })
            .childrenMargin(() => 48)
            .compactMarginBetween(() => 28)
            .compactMarginPair(() => 36)
            .siblingsMargin(() => 28)
            .buttonContent(({ node }) => {
                if (node.data._spacer) return '';
                const count = node.data._directSubordinates || 0;
                return `<div style="color:${textPrimary};border-radius:999px;padding:2px 7px;font-size:11px;font-weight:600;background:${cardBg};border:1px solid ${cardBorder};box-shadow:0 1px 3px rgba(0,0,0,.12);">
                    ${node.children ? '−' : '+'} ${count}
                </div>`;
            })
            .nodeContent((d) => {
                const item = d.data;

                // Nodo espaciador para saltos de nivel: dibuja conector vertical continuo sin tarjeta
                if (item._spacer) {
                    const lineStyle = item.es_staff
                        ? 'border-left: 2px dashed #d97706;'
                        : `border-left: 2px solid ${isDark ? '#475569' : '#94a3b8'};`;
                    return `<div style="width:100%;height:100%;display:flex;justify-content:center;align-items:stretch;pointer-events:none;">
                        <div style="height:100%;${lineStyle}"></div>
                    </div>`;
                }

                // Raíz virtual cuando existen múltiples dependencias
                if (item._virtual) {
                    return `<div style="width:100%;height:100%;border-radius:12px;background:${cardBg};border:2px solid #2563eb;display:flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 4px 12px rgba(0,0,0,.08);font-family:Inter,sans-serif;">
                        <span style="font-size:13px;font-weight:700;color:${textPrimary};">${escapeHtml(item.nombre)}</span>
                    </div>`;
                }

                const accent = levelAccent(item.nivel_jerarquico, item.es_staff);
                const depColor = item.dependencia_id ? depColorMap.get(String(item.dependencia_id)) : null;
                const resolvedCardBg = depColor ? depColor.cardBg : cardBg;
                const borderCss = item.es_staff
                    ? `2px dashed ${accent}`
                    : (depColor ? `1.5px solid ${depColor.stroke}` : `1px solid ${cardBorder}`);
                const topBarCss = item.es_staff
                    ? `border-top: 4px dashed ${accent};`
                    : `border-top: 4px solid ${accent};`;
                const depShortLabel = item.dependencia_siglas || item.dependencia_nombre || '';
                const depPillHtml = depColor && depShortLabel
                    ? `<span style="font-size:9.5px;font-weight:700;padding:1px 6px;border-radius:999px;background:${depColor.pillBg};border:1px solid ${depColor.pillBorder};color:${depColor.pillText};max-width:95px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escapeHtml(item.dependencia_nombre || depShortLabel)}">${escapeHtml(depShortLabel)}</span>`
                    : '';

                const defaultAvatar = '/assets/media/avatars/blank.png';
                const avatarSize = isCompact ? 26 : 34;
                const avatarBorder = depColor ? depColor.stroke : cardBorder;

                const titularHtml = item.titular
                    ? `<div style="margin-top:6px;padding-top:6px;border-top:1px solid ${cardBorder};display:flex;align-items:center;gap:8px;min-width:0;">
                            <img src="${escapeHtml(item.titular.avatar_url || defaultAvatar)}"
                                 alt="${escapeHtml(item.titular.nombre_completo)}"
                                 crossorigin="anonymous"
                                 onerror="this.onerror=null;this.src='${defaultAvatar}';"
                                 style="width:${avatarSize}px;height:${avatarSize}px;border-radius:9999px;object-fit:cover;flex-shrink:0;border:1.5px solid ${avatarBorder};background:${badgeBg};" />
                            <div style="min-width:0;flex:1;">
                                <div style="font-size:11.5px;font-weight:600;color:${textPrimary};white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escapeHtml(item.titular.nombre_completo)}">
                                    ${escapeHtml(item.titular.nombre_completo)}
                                </div>
                                <div style="font-size:10.5px;color:${textSecondary};white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escapeHtml(item.titular.puesto)}">
                                    ${escapeHtml(item.titular.puesto)}
                                </div>
                                ${!isCompact ? `<div style="font-size:10px;color:${textSecondary};opacity:.85;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(item.titular.correo)}</div>` : ''}
                            </div>
                       </div>`
                    : `<div style="margin-top:6px;padding-top:6px;border-top:1px solid ${cardBorder};display:flex;align-items:center;gap:8px;">
                            <img src="${defaultAvatar}"
                                 alt="Vacante"
                                 style="width:${avatarSize}px;height:${avatarSize}px;border-radius:9999px;object-fit:cover;flex-shrink:0;border:1px dashed ${cardBorder};opacity:.55;" />
                            <span style="font-size:11px;font-style:italic;color:${textSecondary};">Sin titular asignado</span>
                       </div>`;

                const actionsHtml = cfg.canEdit
                    ? `<div style="display:flex;gap:6px;margin-top:8px;">
                            <button type="button" data-org-action="add-sub" data-area-id="${item.area_id}"
                                style="flex:1;padding:3px 6px;font-size:11px;font-weight:600;border-radius:6px;border:1px solid ${accent};background:transparent;color:${accent};cursor:pointer;">
                                + Sub
                            </button>
                            <button type="button" data-org-action="edit" data-area-id="${item.area_id}"
                                style="flex:1;padding:3px 6px;font-size:11px;font-weight:600;border-radius:6px;border:1px solid ${cardBorder};background:${badgeBg};color:${textPrimary};cursor:pointer;">
                                Editar
                            </button>
                       </div>`
                    : '';

                const isOwnAreaInFullView = Boolean(scopeSwitchEl)
                    && currentScope === 'completo'
                    && areasPropiasSet.has(Number(item.area_id));

                return `<div style="width:100%;height:100%;box-sizing:border-box;border-radius:12px;background:${resolvedCardBg};border:${borderCss};${topBarCss}padding:10px 12px;display:flex;flex-direction:column;justify-content:space-between;box-shadow:${isOwnAreaInFullView ? '0 0 0 2px #0284c7, 0 4px 14px rgba(15,23,42,.12)' : '0 4px 14px rgba(15,23,42,.08)'};font-family:Inter,sans-serif;overflow:hidden;">
                    <div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px;">
                            <span style="font-size:10px;font-weight:700;padding:2px 6px;border-radius:999px;background:${badgeBg};color:${accent};">
                                N${escapeHtml(item.nivel_jerarquico)} · ${escapeHtml(item.tipo_unidad)}
                            </span>
                            <div style="display:flex;align-items:center;gap:4px;min-width:0;">
                                ${depPillHtml}
                                ${isOwnAreaInFullView ? `<span style="font-size:9.5px;font-weight:700;padding:1px 6px;border-radius:999px;background:#e0f2fe;color:#0369a1;">Tu alcance</span>` : ''}
                                ${item.es_staff ? `<span style="font-size:9.5px;font-weight:700;padding:1px 6px;border-radius:999px;background:#fef3c7;color:#b45309;">Staff</span>` : ''}
                            </div>
                        </div>
                        <div style="font-size:12.5px;font-weight:700;color:${textPrimary};line-height:1.25;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;" title="${escapeHtml(item.nombre)}">
                            ${escapeHtml(item.nombre)}
                        </div>
                        ${!isCompact ? `<div style="font-size:10.5px;color:${textSecondary};margin-top:2px;">${escapeHtml(item.codigo)}${item.siglas ? ' · ' + escapeHtml(item.siglas) : ''}</div>` : ''}
                        ${titularHtml}
                    </div>
                    ${actionsHtml}
                </div>`;
            })
            .linkUpdate(function (d) {
                const isStaffLink = Boolean(d.data?.es_staff);
                d3.select(this)
                    .attr('stroke', isStaffLink ? '#d97706' : (isDark ? '#475569' : '#94a3b8'))
                    .attr('stroke-width', d.data?._upToTheRootHighlighted ? 3 : 2)
                    .attr('stroke-dasharray', isStaffLink ? '6,4' : null);
            })
            .onExpandOrCollapse(() => {
                scheduleDrawDependencyFrames();
            })
            .render()
            .expandAll()
            .fit();

        scheduleDrawDependencyFrames();
    };

    const updateVersionUI = (version) => {
        currentVersion = version;
        if (!version) return;

        if (versionBadgeEl) {
            const labels = {
                borrador: { text: `v${version.numero_version} · Borrador editable`, cls: 'kt-badge kt-badge-warning kt-badge-outline' },
                definitiva: { text: `v${version.numero_version} · Definitiva vigente (Inmutable)`, cls: 'kt-badge kt-badge-success kt-badge-outline' },
                historica: { text: `v${version.numero_version} · Histórica (Solo lectura)`, cls: 'kt-badge kt-badge-secondary kt-badge-outline' },
            };
            const info = labels[version.estado] || labels.borrador;
            versionBadgeEl.className = info.cls;
            versionBadgeEl.textContent = info.text;
        }

        if (actaLinkEl) {
            if (version.acta_url) {
                actaLinkEl.href = version.acta_url;
                actaLinkEl.classList.remove('hidden');
                actaLinkEl.title = `Acta ${version.acta_numero || ''} (${version.acta_fecha || ''}) · SHA-256: ${version.acta_archivo_sha256 || ''}`;
            } else {
                actaLinkEl.classList.add('hidden');
            }
        }

        if (btnEmitir) {
            if (cfg.canEmit && version.estado === 'borrador') {
                btnEmitir.classList.remove('hidden');
                btnEmitir.dataset.versionId = String(version.id);
            } else {
                btnEmitir.classList.add('hidden');
            }
        }

        if (btnCargarBorrador && cfg.canEdit) {
            if (version.estado !== 'borrador') {
                btnCargarBorrador.classList.remove('hidden');
                if (btnCargarBorradorLabel) {
                    btnCargarBorradorLabel.textContent = cfg.borradorId
                        ? `Reeditar borrador v${cfg.borradorVersion}`
                        : 'Cargar borrador';
                }
            } else {
                btnCargarBorrador.classList.add('hidden');
            }
        }
    };

    const updateScopeUI = (totalUnidades = null) => {
        if (!scopeSwitchEl) return;

        scopeSwitchEl.querySelectorAll('button[data-org-scope]').forEach((btn) => {
            const active = btn.dataset.orgScope === currentScope;
            btn.classList.toggle('kt-btn-primary', active);
            btn.classList.toggle('kt-btn-ghost', !active);
        });

        if (scopeCountBadgeEl) {
            const count = totalUnidades !== null
                ? Number(totalUnidades)
                : Number(currentScope === 'completo' ? scopeCountBadgeEl.dataset.totalCount : scopeCountBadgeEl.dataset.miCount);
            if (currentScope === 'completo') {
                scopeCountBadgeEl.textContent = `${count} ${count === 1 ? 'unidad total' : 'unidades totales'} · Completo`;
            } else {
                scopeCountBadgeEl.textContent = `${count} ${count === 1 ? 'unidad visible' : 'unidades visibles'} · Mi estructura`;
            }
        }

        if (scopeFooterLabelEl) {
            scopeFooterLabelEl.textContent = currentScope === 'completo'
                ? 'Solo lectura · Estructura organizacional pública completa'
                : 'Solo lectura · Encapsulado a tu alcance jerárquico';
        }

        if (searchInput) {
            searchInput.placeholder = currentScope === 'completo'
                ? 'Buscar en todo el organigrama...'
                : 'Buscar en mi estructura...';
        }
    };

    const loadTree = async () => {
        const params = new URLSearchParams();
        const vId = versionSelect?.value || cfg.initialVersionId;
        const dId = depSelect?.value || '';

        if (vId) params.set('version_id', vId);
        if (dId) params.set('dependencia_id', dId);
        if (scopeSwitchEl) params.set('alcance', currentScope);

        try {
            const resp = await fetch(`${cfg.treeUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const json = await resp.json();
            cfg.requierePassword = Boolean(json.requiere_password);
            rawNodes = Array.isArray(json.nodos) ? json.nodos : [];
            areasPropiasSet = new Set(
                Array.isArray(json.areas_propias_ids) ? json.areas_propias_ids.map((id) => Number(id)) : []
            );
            updateVersionUI(json.version);
            updateScopeUI(typeof json.total_unidades === 'number' ? json.total_unidades : rawNodes.length);
            renderChart(rawNodes);
            syncPasswordFieldVisibility();
        } catch (err) {
            notify('error', 'Error al cargar el organigrama', err.message || '');
        }
    };

    const syncPasswordFieldVisibility = () => {
        const pwdWrap = document.getElementById('node_password_wrapper');
        const pwdInput = document.getElementById('node_password');
        if (!pwdWrap || !pwdInput) return;

        if (cfg.requierePassword) {
            pwdWrap.classList.remove('hidden');
            pwdInput.required = true;
        } else {
            pwdWrap.classList.add('hidden');
            pwdInput.required = false;
            pwdInput.value = '';
        }
    };

    const openNodeModal = ({ mode, node = null, parentNode = null }) => {
        const form = document.getElementById('form_organigrama_nodo');
        const titleEl = document.getElementById('modal_nodo_title');
        if (!form) return;

        form.reset();
        document.getElementById('node_area_id').value = '';
        document.getElementById('node_password').value = '';
        const nodeVerInput = document.getElementById('node_version_id');
        if (nodeVerInput) {
            nodeVerInput.value = currentVersion && currentVersion.estado === 'borrador' ? String(currentVersion.id) : '';
        }

        if (mode === 'edit' && node) {
            titleEl.textContent = `Editar unidad: ${node.nombre}`;
            document.getElementById('node_area_id').value = String(node.area_id);
            document.getElementById('node_dependencia_id').value = String(node.dependencia_id || '');
            document.getElementById('node_area_padre_id').value = node.area_padre_id ? String(node.area_padre_id) : '';
            document.getElementById('node_tipo_unidad_id').value = String(node.tipo_unidad_id || '');
            document.getElementById('node_nivel_jerarquico').value = String(node.nivel_jerarquico || 1);
            document.getElementById('node_codigo').value = node.codigo || '';
            document.getElementById('node_siglas').value = node.siglas || '';
            document.getElementById('node_nombre').value = node.nombre || '';
            document.getElementById('node_titular_usuario_id').value = node.titular?.usuario_id ? String(node.titular.usuario_id) : '';
            document.getElementById('node_titular_puesto_cargo_id').value = node.titular?.puesto_cargo_id ? String(node.titular.puesto_cargo_id) : '';
        } else if (mode === 'add-sub' && parentNode) {
            titleEl.textContent = `Nueva unidad subordinada a: ${parentNode.nombre}`;
            document.getElementById('node_dependencia_id').value = String(parentNode.dependencia_id || '');
            document.getElementById('node_area_padre_id').value = String(parentNode.area_id);
            document.getElementById('node_nivel_jerarquico').value = String(Number(parentNode.nivel_jerarquico || 1) + 1);
        } else {
            titleEl.textContent = 'Nueva unidad organizacional';
            document.getElementById('node_nivel_jerarquico').value = '1';
        }

        // Refrescar selects KTSelect si están inicializados
        form.querySelectorAll('select[data-kt-select="true"]').forEach((sel) => {
            if (window.KTSelect && typeof window.KTSelect.getInstance === 'function') {
                window.KTSelect.getInstance(sel)?.update?.();
            }
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        });

        syncPasswordFieldVisibility();
        openKtModal('modal_organigrama_nodo');
    };

    // Delegación de clics en botones + Sub / Editar dentro de las tarjetas SVG/HTML
    chartContainer.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-org-action]');
        if (!btn) return;
        event.stopPropagation();

        const action = btn.dataset.orgAction;
        const areaId = Number(btn.dataset.areaId);
        const node = rawNodes.find((n) => Number(n.area_id) === areaId);
        if (!node) return;

        if (action === 'add-sub') {
            openNodeModal({ mode: 'add-sub', parentNode: node });
        } else if (action === 'edit') {
            openNodeModal({ mode: 'edit', node });
        }
    });

    btnNuevoNodo?.addEventListener('click', () => openNodeModal({ mode: 'create' }));

    // Cargar o reeditar borrador
    btnCargarBorrador?.addEventListener('click', async () => {
        if (cfg.borradorId && versionSelect) {
            versionSelect.value = String(cfg.borradorId);
            if (window.KTSelect && typeof window.KTSelect.getInstance === 'function') {
                window.KTSelect.getInstance(versionSelect)?.update?.();
            }
            await loadTree();
            notify('success', `Borrador v${cfg.borradorVersion} cargado para edición`);
            return;
        }

        const baseInput = document.getElementById('borrador_base_version_id');
        if (baseInput && currentVersion) {
            baseInput.value = String(currentVersion.id);
        }
        const pwdInput = document.getElementById('borrador_password');
        if (pwdInput) pwdInput.value = '';
        openKtModal('modal_organigrama_borrador');
    });

    document.getElementById('form_organigrama_borrador')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formData = new FormData(event.currentTarget);

        try {
            const resp = await fetch(cfg.createDraftUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': cfg.csrfToken,
                    Accept: 'application/json',
                },
                body: formData,
            });
            const json = await resp.json();
            if (!resp.ok) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'No se pudo cargar el borrador');
                notify('error', 'Error al cargar borrador', firstErr);
                return;
            }

            closeKtModal('modal_organigrama_borrador');
            notify('success', json.message || 'Borrador cargado para edición');
            window.location.href = `${window.location.pathname}?version_id=${json.version?.id || ''}`;
        } catch (err) {
            notify('error', 'Error de red', err.message || '');
        }
    });

    // Guardar nodo (alta o edición)
    document.getElementById('form_organigrama_nodo')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const formData = new FormData(form);

        try {
            const resp = await fetch(cfg.saveNodeUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': cfg.csrfToken,
                    Accept: 'application/json',
                },
                body: formData,
            });

            const json = await resp.json();
            if (!resp.ok) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'Error de validación');
                notify('error', 'No se pudo guardar', firstErr);
                return;
            }

            closeKtModal('modal_organigrama_nodo');
            notify('success', json.message || 'Unidad guardada');

            // Si se creó un borrador nuevo o se actualizó, recargamos la página si cambió el catálogo de versiones
            if (json.borrador_id && versionSelect) {
                const existsOpt = Array.from(versionSelect.options).some((o) => o.value === String(json.borrador_id));
                if (!existsOpt) {
                    window.location.href = `${window.location.pathname}?version_id=${json.borrador_id}`;
                    return;
                }
                versionSelect.value = String(json.borrador_id);
            }

            await loadTree();
        } catch (err) {
            notify('error', 'Error de red', err.message || '');
        }
    });

    // Emitir versión definitiva (Acta PDF + Contraseña)
    btnEmitir?.addEventListener('click', () => {
        const versionIdInput = document.getElementById('emit_version_id');
        if (versionIdInput && currentVersion) {
            versionIdInput.value = String(currentVersion.id);
        }
        openKtModal('modal_organigrama_emitir');
    });

    document.getElementById('form_organigrama_emitir')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const formData = new FormData(form);

        try {
            const resp = await fetch(cfg.emitUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': cfg.csrfToken,
                    Accept: 'application/json',
                },
                body: formData,
            });
            const json = await resp.json();
            if (!resp.ok) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'No se pudo emitir la versión');
                notify('error', 'Emisión rechazada', firstErr);
                return;
            }

            closeKtModal('modal_organigrama_emitir');
            notify('success', json.message || 'Versión definitiva emitida');
            window.location.href = `${window.location.pathname}?version_id=${json.version?.id || ''}`;
        } catch (err) {
            notify('error', 'Error al emitir', err.message || '');
        }
    });

    // Controles del diagrama
    versionSelect?.addEventListener('change', loadTree);
    depSelect?.addEventListener('change', loadTree);

    scopeSwitchEl?.addEventListener('click', (event) => {
        const btn = event.target.closest('button[data-org-scope]');
        if (!btn) return;
        const nextScope = btn.dataset.orgScope === 'completo' ? 'completo' : 'mi_estructura';
        if (nextScope === currentScope) return;
        currentScope = nextScope;
        updateScopeUI();
        loadTree();
    });

    btnEmptyVerCompleto?.addEventListener('click', () => {
        currentScope = 'completo';
        updateScopeUI();
        loadTree();
    });

    btnDepFrames?.addEventListener('click', () => {
        showDepFrames = !showDepFrames;
        btnDepFrames.classList.toggle('kt-btn-primary', showDepFrames);
        btnDepFrames.classList.toggle('kt-btn-outline', !showDepFrames);
        drawDependencyFrames();
    });

    layoutSelect?.addEventListener('change', () => {
        currentLayout = layoutSelect.value || 'top';
        if (chart) {
            chart.layout(currentLayout).render().fit();
            scheduleDrawDependencyFrames();
        }
    });

    btnCompact?.addEventListener('click', () => {
        isCompact = !isCompact;
        btnCompact.classList.toggle('kt-btn-primary', isCompact);
        btnCompact.classList.toggle('kt-btn-outline', !isCompact);
        renderChart(rawNodes);
    });

    // Búsqueda con resaltado en vivo
    searchInput?.addEventListener('input', () => {
        if (!chart) return;
        const term = searchInput.value.trim().toLowerCase();
        chart.clearHighlighting();
        if (!term) {
            chart.fit();
            return;
        }

        const matches = rawNodes.filter((n) => {
            const haystack = [
                n.nombre,
                n.codigo,
                n.siglas,
                n.tipo_unidad,
                n.titular?.nombre_completo,
                n.titular?.puesto,
                n.titular?.correo,
            ]
                .filter(Boolean)
                .join(' ')
                .toLowerCase();
            return haystack.includes(term);
        });

        matches.forEach((m) => {
            chart.setUpToTheRootHighlighted(String(m.area_id));
        });

        if (matches.length > 0) {
            chart.setCentered(String(matches[0].area_id)).render();
            scheduleDrawDependencyFrames();
        }
    });

    document.getElementById('btn_org_zoom_in')?.addEventListener('click', () => chart?.zoomIn());
    document.getElementById('btn_org_zoom_out')?.addEventListener('click', () => chart?.zoomOut());
    document.getElementById('btn_org_fit')?.addEventListener('click', () => chart?.fit());
    document.getElementById('btn_org_expand')?.addEventListener('click', () => {
        chart?.expandAll().fit();
        scheduleDrawDependencyFrames();
    });
    document.getElementById('btn_org_collapse')?.addEventListener('click', () => {
        chart?.collapseAll().fit();
        scheduleDrawDependencyFrames();
    });
    const imageUrlToDataUrl = (url, fallbackUrl = '/assets/media/avatars/blank.png') => new Promise((resolve) => {
        if (!url || url.startsWith('data:')) {
            resolve(url || '');
            return;
        }
        const loadAsDataUrl = (src, allowFallback) => {
            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => {
                try {
                    const c = document.createElement('canvas');
                    c.width = img.naturalWidth || 64;
                    c.height = img.naturalHeight || 64;
                    const ctx = c.getContext('2d');
                    ctx.drawImage(img, 0, 0);
                    resolve(c.toDataURL('image/png'));
                } catch {
                    if (allowFallback && fallbackUrl && src !== fallbackUrl) {
                        loadAsDataUrl(fallbackUrl, false);
                    } else {
                        resolve('');
                    }
                }
            };
            img.onerror = () => {
                if (allowFallback && fallbackUrl && src !== fallbackUrl) {
                    loadAsDataUrl(fallbackUrl, false);
                } else {
                    resolve('');
                }
            };
            img.src = src;
        };
        loadAsDataUrl(url, true);
    });

    const exportHighResPng = async () => {
        if (!chart || !chartContainer) return;
        drawDependencyFrames();

        const svgEl = chartContainer.querySelector('svg.svg-chart-container');
        const chartGroup = svgEl?.querySelector('g.chart');
        if (!svgEl || !chartGroup) {
            chart?.exportImg({ full: true, scale: 4, save: true });
            return;
        }

        const btnPng = document.getElementById('btn_org_export_png');
        const originalHtml = btnPng?.innerHTML;
        if (btnPng) {
            btnPng.disabled = true;
            btnPng.innerHTML = '<i class="ki-filled ki-arrows-circle"></i> Generando...';
        }

        try {
            const bbox = chartGroup.getBBox();
            const pad = 40;
            const fullW = Math.max(400, Math.ceil(bbox.width + pad * 2));
            const fullH = Math.max(300, Math.ceil(bbox.height + pad * 2));

            // Escala nativa 2.5x (calidad impresión/Retina) protegida contra límites de canvas del navegador
            const maxSide = 12000;
            const maxPixels = 64000000;
            let pixelScale = 2.5;
            if (fullW * pixelScale > maxSide) pixelScale = maxSide / fullW;
            if (fullH * pixelScale > maxSide) pixelScale = Math.min(pixelScale, maxSide / fullH);
            if (fullW * fullH * pixelScale * pixelScale > maxPixels) {
                pixelScale = Math.min(pixelScale, Math.sqrt(maxPixels / (fullW * fullH)));
            }
            pixelScale = Math.max(1, pixelScale);

            const clonedSvg = svgEl.cloneNode(true);
            clonedSvg.removeAttribute('style');
            clonedSvg.setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns', 'http://www.w3.org/2000/svg');
            clonedSvg.setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xlink', 'http://www.w3.org/1999/xlink');
            clonedSvg.setAttribute('width', String(fullW));
            clonedSvg.setAttribute('height', String(fullH));
            clonedSvg.setAttribute('viewBox', `${bbox.x - pad} ${bbox.y - pad} ${fullW} ${fullH}`);

            const clonedChartGroup = clonedSvg.querySelector('g.chart');
            if (clonedChartGroup) {
                clonedChartGroup.removeAttribute('transform');
            }

            // Limpiar referencias de fragmentos locales como hace d3-org-chart
            const fragment = `${window.location.href}#`;
            const walker = document.createTreeWalker(clonedSvg, NodeFilter.SHOW_ELEMENT, null);
            while (walker.nextNode()) {
                const el = walker.currentNode;
                for (let i = 0; i < el.attributes.length; i += 1) {
                    const attr = el.attributes[i];
                    if (attr.value && attr.value.includes(fragment)) {
                        attr.value = attr.value.replace(fragment, '#');
                    }
                }
            }

            // Incrustar TODOS los avatares como Data URL (cualquier URL externa en foreignObject bloquea el canvas)
            const fallbackSvgAvatar = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="32" fill="#e2e8f0"/><circle cx="32" cy="24" r="11" fill="#94a3b8"/><path d="M12 56c2-11 10-17 20-17s18 6 20 17" fill="#94a3b8"/></svg>'
            );
            const imgs = Array.from(clonedSvg.querySelectorAll('img'));
            const cache = new Map();
            await Promise.all(imgs.map(async (imgEl) => {
                const src = imgEl.getAttribute('src') || '';
                if (!cache.has(src)) {
                    cache.set(src, await imageUrlToDataUrl(src));
                }
                const dataUrl = cache.get(src) || fallbackSvgAvatar;
                imgEl.setAttribute('src', dataUrl);
                imgEl.removeAttribute('onerror');
                imgEl.removeAttribute('crossorigin');
            }));

            const serialized = new XMLSerializer().serializeToString(clonedSvg);
            // IMPORTANTE: usar data:image/svg+xml (NO blob:) para evitar canvas tainted con foreignObject en Chromium
            const svgDataUrl = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(serialized)}`;

            await new Promise((resolve, reject) => {
                const rasterImg = new Image();
                rasterImg.onload = () => {
                    try {
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.round(fullW * pixelScale);
                        canvas.height = Math.round(fullH * pixelScale);
                        const ctx = canvas.getContext('2d');
                        ctx.fillStyle = isDarkMode() ? '#111827' : '#ffffff';
                        ctx.fillRect(0, 0, canvas.width, canvas.height);
                        ctx.imageSmoothingEnabled = true;
                        ctx.imageSmoothingQuality = 'high';
                        ctx.drawImage(rasterImg, 0, 0, canvas.width, canvas.height);

                        const verSlug = currentVersion?.numero_version
                            ? `v${String(currentVersion.numero_version).replace(/\./g, '_')}`
                            : 'diagrama';
                        const filename = `organigrama_${verSlug}_HD.png`;

                        canvas.toBlob((pngBlob) => {
                            if (!pngBlob) {
                                reject(new Error('No se pudo generar el archivo PNG.'));
                                return;
                            }
                            const dlUrl = URL.createObjectURL(pngBlob);
                            const link = document.createElement('a');
                            link.download = filename;
                            link.href = dlUrl;
                            document.body.appendChild(link);
                            link.click();
                            document.body.removeChild(link);
                            setTimeout(() => URL.revokeObjectURL(dlUrl), 1500);
                            resolve();
                        }, 'image/png', 1.0);
                    } catch (err) {
                        reject(err);
                    }
                };
                rasterImg.onerror = () => {
                    reject(new Error('No se pudo rasterizar el SVG del organigrama.'));
                };
                rasterImg.src = svgDataUrl;
            });
        } catch (err) {
            notify('warning', 'Usando exportación PNG estándar', err?.message || '');
            chart?.exportImg({ full: true, scale: 4, save: true });
        } finally {
            if (btnPng && originalHtml !== undefined) {
                btnPng.disabled = false;
                btnPng.innerHTML = originalHtml;
            }
        }
    };

    document.getElementById('btn_org_export_svg')?.addEventListener('click', () => {
        drawDependencyFrames();
        chart?.exportSvg();
    });
    document.getElementById('btn_org_export_png')?.addEventListener('click', () => {
        exportHighResPng();
    });
    document.getElementById('btn_org_export_md')?.addEventListener('click', () => {
        if (!cfg.exportMdUrl) return;
        const params = new URLSearchParams();
        const vId = versionSelect?.value || cfg.initialVersionId;
        const dId = depSelect?.value || '';
        if (vId) params.set('version_id', vId);
        if (dId) params.set('dependencia_id', dId);
        if (scopeSwitchEl) params.set('alcance', currentScope);
        window.location.href = `${cfg.exportMdUrl}?${params.toString()}`;
    });
    document.getElementById('btn_org_ayuda')?.addEventListener('click', () => {
        openKtModal('modal_organigrama_ayuda');
    });

    // Pantalla completa con controles y modales dentro del contenedor + chart.fit() automático
    btnFullscreen?.addEventListener('click', async () => {
        if (!stageEl) return;
        try {
            if (!document.fullscreenElement) {
                await stageEl.requestFullscreen();
            } else {
                await document.exitFullscreen();
            }
        } catch (err) {
            notify('warning', 'Pantalla completa no disponible', err.message || '');
        }
    });

    const resizeAndFitChart = () => {
        if (!chart || !chartContainer) return;
        const rect = chartContainer.getBoundingClientRect();
        const w = Math.floor(rect.width || chartContainer.clientWidth || 0);
        const h = Math.floor(rect.height || chartContainer.clientHeight || 0);
        if (w > 100 && h > 100) {
            chart.svgWidth(w).svgHeight(h).render().fit();
        } else {
            chart.fit();
        }
        scheduleDrawDependencyFrames();
    };

    document.addEventListener('fullscreenchange', () => {
        const isFs = document.fullscreenElement === stageEl;
        stageEl?.classList.toggle('org-fullscreen-active', isFs);
        if (btnFullscreen) {
            btnFullscreen.innerHTML = isFs
                ? '<i class="ki-filled ki-exit-right-corner"></i> Salir'
                : '<i class="ki-filled ki-maximize"></i> Pantalla completa';
        }
        requestAnimationFrame(() => {
            resizeAndFitChart();
            setTimeout(resizeAndFitChart, 220);
        });
    });

    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(resizeAndFitChart, 150);
    });

    // Carga inicial
    loadTree();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initOrganigramaDiagram);
} else {
    initOrganigramaDiagram();
}
