'use strict';

// Variables globales de configuración
let STORE_URL = '';
let UPDATE_URL_TEMPLATE = '';
let DESTROY_URL_TEMPLATE = '';
let PARENT_ID = '';

var KTCatalogosTable = (function () {
    var init = function () {
        var datatableEl = document.getElementById('kt_datatable_catalogos');
        var configEl = document.getElementById('catalogos-config');

        if (!datatableEl || !configEl) return;

        // Leer configuración
        const API_URL = configEl.dataset.apiUrl;
        const INDEX_URL = configEl.dataset.indexUrl;
        
        STORE_URL = configEl.dataset.storeUrl;
        UPDATE_URL_TEMPLATE = configEl.dataset.updateUrl;
        DESTROY_URL_TEMPLATE = configEl.dataset.destroyUrl;
        PARENT_ID = configEl.dataset.parentId;

        var finalEndpoint = API_URL + (PARENT_ID ? '/' + PARENT_ID : '');

        var datatable = new KTDataTable(datatableEl, {
            apiEndpoint: finalEndpoint,
            requestMethod: 'GET',
            search: { delay: 400, key: 'search' },
            mapResponse: function (response) { return response; },
            columns: {
                orden: { title: 'Ord.', render: function(val) { return `<span class="font-mono text-gray-500">${val}</span>`; } },
                etiqueta: {
                    title: 'Etiqueta',
                    render: function (value, row) {
                        // Lógica: Si tiene hijos > 0 es Carpeta, si no es Archivo
                        var icon = row.hijos_count > 0 
                            ? '<span class="text-yellow-500 mr-2"><i class="ki-filled ki-folder fs-2"></i></span>&nbsp;&nbsp;'
                            : '<span class="text-gray-500 mr-2"><i class="ki-filled ki-file-sheet"></i></span>&nbsp;&nbsp;';
                        
                        var url = INDEX_URL + "?parent_id=" + row.id;
                        return `<a href="${url}" class="text-gray-800 font-bold hover:text-blue-600 flex items-center">${icon} ${value}</a>`;
                    }
                },
                catalogo: { title: 'Clave', render: function(val) { return `<code class="bg-gray-100 text-pink-600 px-2 py-1 rounded text-xs">${val}</code>`; } },
                valor: { title: 'Valor' },
                activo: {
                    title: 'Estado',
                    render: function (val) {
                        return val 
                            ? '<span class="badge badge-light-success">Activo</span>'
                            : '<span class="badge badge-light-danger">Inactivo</span>';
                    }
                },
                actions: {
                    title: 'Acciones',
                    render: function(value, row) {
                        var rowData = JSON.stringify(row).replace(/"/g, '&quot;');
                        var deleteUrl = DESTROY_URL_TEMPLATE.replace('/0', '/' + row.id); 

                        return `
                            <div class="flex justify-end gap-2">
                                <button class="btn btn-icon btn-sm btn-light-primary" onclick="window.editItem(${rowData})">
                                    <i class="ki-outline ki-pencil fs-3"></i>
                                </button>
                                <button class="btn btn-icon btn-sm btn-light-danger" onclick="window.confirmDelete('${deleteUrl}')">
                                    <i class="ki-outline ki-trash fs-3"></i>
                                </button>
                            </div>`;
                    }
                }
            },
            pageSize: 10,
        });

        var searchInput = document.querySelector('[data-kt-datatable-search="#kt_datatable_catalogos"]');
        if (searchInput) {
            searchInput.addEventListener('keyup', function (e) {
                if (e.key === 'Enter' || e.keyCode === 13) datatable.search(e.target.value);
            });
        }
    };

    return { init: function () { init(); } };
})();

// --- LÓGICA DEL MODAL (Usando KTModal) ---
const getEl = (id) => document.getElementById(id);

window.openModal = function() {
    const formElement = getEl('form_catalogo');
    const methodInput = getEl('form_method');
    const titleElement = getEl('modal_title');
    const inputActivo = getEl('input_activo');
    const inputOrden = getEl('input_orden');
    const inputEtiqueta = getEl('input_etiqueta');
    
    // 1. Resetear
    formElement.reset();
    methodInput.value = 'POST';
    formElement.action = STORE_URL;
    titleElement.innerText = PARENT_ID ? 'Nueva Opción' : 'Nuevo Catálogo Raíz';
    
    inputActivo.checked = true;
    inputOrden.value = 0; 

    // 2. Mostrar con Metronic
    const modalEl = getEl('modal_catalogo');
    const modal = KTModal.getInstance(modalEl);
    if (modal) {
        modal.show();
        setTimeout(() => inputEtiqueta.focus(), 300); // Pequeño delay para la animación
    } else {
        // Fallback por si la instancia no existe (ej. Bootstrap nativo)
        new bootstrap.Modal(modalEl).show();
    }
};

window.editItem = function(row) {
    const formElement = getEl('form_catalogo');
    const methodInput = getEl('form_method');
    const titleElement = getEl('modal_title');

    titleElement.innerText = 'Editar: ' + row.etiqueta;
    getEl('input_etiqueta').value = row.etiqueta;
    getEl('input_catalogo').value = row.catalogo;
    getEl('input_valor').value = row.valor !== '-' ? row.valor : '';
    getEl('input_orden').value = row.orden;
    getEl('input_activo').checked = row.activo;

    methodInput.value = 'PUT';
    
    var url = UPDATE_URL_TEMPLATE.replace('/0', '/' + row.id);
    formElement.action = url;

    // Mostrar con Metronic
    const modalEl = getEl('modal_catalogo');
    const modal = KTModal.getInstance(modalEl);
    modal?.show();
};

// --- LÓGICA DE ELIMINACIÓN (Usando KTModal) ---

window.confirmDelete = function(url) {
    const deleteForm = getEl('delete_form_generic');
    deleteForm.action = url;
    
    const modalEl = getEl('modal_delete_confirm');
    const modal = KTModal.getInstance(modalEl);
    modal?.show();
};

window.submitDelete = function() {
    getEl('delete_form_generic').submit();
};


// --- INICIALIZACIÓN ---
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() {
        KTCatalogosTable.init();
        setupSlugListener();
    });
} else {
    KTCatalogosTable.init();
    setupSlugListener();
}

function setupSlugListener() {
    const inputEtiqueta = document.getElementById('input_etiqueta');
    const inputCatalogo = document.getElementById('input_catalogo');
    const methodInput = document.getElementById('form_method');

    if (inputEtiqueta && inputCatalogo) {
        inputEtiqueta.addEventListener('input', function() {
            if (methodInput.value === 'POST') {
                let text = this.value;
                let slug = text.normalize("NFD").replace(/[\u0300-\u036f]/g, "")
                               .toUpperCase().replace(/[^A-Z0-9\s]/g, '').replace(/\s+/g, '_');
                let prefix = PARENT_ID ? 'OPC_' : 'SYS_';
                inputCatalogo.value = prefix + slug;
            }
        });
    }
}