'use strict';

// 1. LEER CONFIGURACIÓN
const configEl = document.getElementById('users-config');
const API_URL = configEl ? configEl.dataset.apiUrl : '';
const EDIT_URL_TEMPLATE = configEl ? configEl.dataset.editUrl : '';
const DESTROY_URL_TEMPLATE = configEl ? configEl.dataset.destroyUrl : '';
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

                        return `
                            <div class="flex justify-end items-center gap-2">
                                <button onclick="window.openActivityHistoryModal(${row.id})" class="group p-2 rounded-md hover:bg-yellow-50 transition" title="Ver Actividad">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500 group-hover:text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </button>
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



// ==========================================
// VARIABLES DE ESTADO (Globales para el modal)
// ==========================================
let currentTimelinePage = 1;
let currentTimelineUser = null;
let timelineIsLoading = false;
let timelineHasMore = true;
let timelineObserver = null;

// ==========================================
// 1. APERTURA DEL MODAL
// ==========================================
window.openActivityHistoryModal = function (userId) {
    console.log('Abriendo timeline para usuario:', userId);

    // 1. Resetear Estado
    currentTimelineUser = userId;
    currentTimelinePage = 1;
    timelineHasMore = true;
    timelineIsLoading = false;

    // 2. Limpiar Contenedor Visual
    const container = document.getElementById('activity_timeline_container');
    if (container) container.innerHTML = '';

    // 3. Resetear Posición del Scroll (CRÍTICO para evitar "memoria fantasma")
    const scrollArea = document.getElementById('modal_activity_scroll_area');
    if (scrollArea) {
        scrollArea.scrollTop = 0;
    }

    // 4. Mostrar Modal (Metronic / Bootstrap logic)
    const modalElement = document.getElementById('modal_activity_history');
    if (modalElement) {
        const modalInstance = KTModal.getInstance(modalElement);
        modalInstance?.show();
    }

    // 5. Iniciar Observador y Cargar Datos
    setupInfiniteScroll();
    loadTimelineData();
}

// ==========================================
// 2. CONFIGURACIÓN DEL SCROLL INFINITO
// ==========================================
function setupInfiniteScroll() {
    // Desconectar observador previo si existe
    if (timelineObserver) timelineObserver.disconnect();

    const scrollArea = document.getElementById('modal_activity_scroll_area');
    const sentinel = document.getElementById('timeline_sentinel');

    // Configuración: Disparar cuando el centinela esté cerca de entrar
    const options = {
        root: scrollArea,
        rootMargin: '100px', // Pre-carga 100px antes de llegar al final
        threshold: 0.1
    };

    timelineObserver = new IntersectionObserver((entries) => {
        // Si el centinela es visible, hay más páginas y no estamos cargando...
        if (entries[0].isIntersecting && timelineHasMore && !timelineIsLoading) {
            console.log('Scroll infinito activado: Cargando página ' + (currentTimelinePage));
            loadTimelineData();
        }
    }, options);

    if (sentinel) timelineObserver.observe(sentinel);
}

// ==========================================
// 3. CARGA DE DATOS (AJAX)
// ==========================================
async function loadTimelineData() {
    // Bloqueo de seguridad
    if (timelineIsLoading || !timelineHasMore) return;

    timelineIsLoading = true;

    // Mostrar spinner
    const loader = document.getElementById('timeline_loading');
    if (loader) loader.classList.remove('hidden');

    try {
        // Petición al Backend
        // NOTA: Asegúrate de quitar &size=X si lo tenías hardcodeado
        const url = `/admin/auditoria/timeline/${currentTimelineUser}?page=${currentTimelinePage}`;

        const response = await fetch(url);
        if (!response.ok) throw new Error('Error de red al cargar timeline');

        const data = await response.json();

        // Procesar Respuesta
        if (data.items && data.items.length > 0) {
            renderTimelineItems(data.items);

            // Configurar siguiente página
            if (data.next_page) {
                currentTimelinePage = data.next_page;
            } else {
                timelineHasMore = false; // Ya no hay más datos en el server
            }
        } else {
            timelineHasMore = false;
            // Mensaje de vacío solo si es la primera página
            if (currentTimelinePage === 1) {
                document.getElementById('activity_timeline_container').innerHTML =
                    '<div class="flex flex-col items-center justify-center py-10 text-muted-foreground"><i class="ki-filled ki-folder-added text-3xl mb-2"></i><span class="text-sm">Sin actividad registrada</span></div>';
            }
        }

    } catch (error) {
        console.error('Error timeline:', error);
        // Opcional: toastr.error('Error cargando historial');
    } finally {
        timelineIsLoading = false;
        if (loader) loader.classList.add('hidden');

        // === AUTO-FILL LOGIC (Solución Paradoja del Centinela) ===
        // Si cargamos datos pero la pantalla es tan grande que el centinela sigue visible...
        // ...cargamos inmediatamente la siguiente tanda.
        if (timelineHasMore) {
            const sentinel = document.getElementById('timeline_sentinel');
            const scrollArea = document.getElementById('modal_activity_scroll_area');

            if (sentinel && scrollArea && isSentinelVisible(sentinel, scrollArea)) {
                console.log('Auto-llenando modal: cargando siguiente página...');
                loadTimelineData();
            }
        }
    }
}

// ==========================================
// 4. RENDERIZADO "FANCY"
// ==========================================
function renderTimelineItems(items) {
    const container = document.getElementById('activity_timeline_container');

    const html = items.map(item => `
        <div class="border-s-2 border-${item.style.color} animate-fade-in-up transition-all duration-300">
            <div class="flex flex-wrap gap-2 items-center ps-3 mb-1">
                
                <span class="text-xs text-secondary-foreground font-bold min-w-[60px]">
                    ${item.date_display}
                </span>
                
                <div class="rounded-full w-1 h-1 bg-gray-300 dark:bg-gray-600"></div>
                
                <div class="flex gap-1 items-center bg-${item.style.color}/10 px-1.5 py-0.5 rounded text-${item.style.color}">
                    <i class="ki-filled ${item.style.icon} text-xs"></i>
                    <span class="text-xs font-mono font-medium leading-none">
                        ${item.time_exact || '--:--'}
                    </span>
                </div>

                <span class="text-[10px] text-muted-foreground italic">
                    (${item.time_human || ''})
                </span>
            </div>
            
            <div class="ps-3 mb-6 relative">
                <div class="absolute -left-[9px] top-1 bottom-0 w-0.5 bg-${item.style.color}/20 h-full rounded-b"></div>

                <p class="text-sm text-foreground font-semibold leading-tight mb-1">
                    ${item.description}
                </p>
                <p class="text-xs text-muted-foreground truncate max-w-full opacity-80 font-mono bg-gray-50 dark:bg-gray-800/50 p-1 rounded inline-block">
                    ${item.detail}
                </p>
            </div>
        </div>
    `).join('');

    container.insertAdjacentHTML('beforeend', html);
}

// ==========================================
// 5. UTILERÍAS
// ==========================================
function isSentinelVisible(sentinel, container) {
    const sentinelRect = sentinel.getBoundingClientRect();
    const containerRect = container.getBoundingClientRect();
    // Verifica si el top del centinela está dentro del área visible del contenedor
    return (sentinelRect.top <= containerRect.bottom + 50); // +50px de margen de error
}