@extends('layouts.backend.base')

@section('content')
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <h1 class="text-xl font-medium leading-none text-mono">
                    Explorador Forense de Auditoría
                </h1>
                <span class="text-sm text-secondary-foreground">
                    Consulta paginada server-side en MongoDB con trazabilidad transversal por Correlation ID y visor Diff
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @can('audit.view')
                    <a href="{{ route('admin.auditoria.dashboard') }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-chart-simple-2 text-base"></i> Tablero Salud
                    </a>
                @endcan
                @can('audit.policies.manage')
                    <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-setting-2 text-base"></i> Políticas
                    </a>
                @endcan
                <button type="button" id="btn_export_csv" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-file-down text-base"></i> Exportar CSV
                </button>
                <button type="button" id="btn_export_json" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-code text-base"></i> Exportar JSON
                </button>
            </div>
        </div>
    </div>

    {{-- Contenedor unificado con gap nativo entre Filtros y Registros Forenses --}}
    <div class="kt-container-fixed pb-10">
        <div class="grid gap-5 lg:gap-7.5">
            {{-- Tarjeta 1: Filtros Forenses Avanzados --}}
            <div class="kt-card">
                <div class="kt-card-header py-4" style="height: auto;">
                    <div class="flex items-center gap-2">
                        <i class="ki-filled ki-filter text-base text-primary"></i>
                        <h3 class="kt-card-title text-sm">Filtros Forenses Avanzados</h3>
                    </div>
                </div>
                <div class="kt-card-content p-5 lg:p-7.5">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Correlation ID</label>
                            <input type="text" id="filter_correlation_id" class="kt-input w-full" placeholder="req-2026-..." value="{{ $filters['correlation_id'] ?? '' }}">
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Módulo</label>
                            <select id="filter_modulo"
                                    class="kt-select"
                                    data-kt-select="true"
                                    data-placeholder="Todos los módulos"
                                    data-kt-select-placeholder="Todos los módulos"
                                    data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'>
                                <option value="">Todos los módulos</option>
                                @foreach($modules as $mod)
                                    <option value="{{ $mod }}" @selected(($filters['modulo'] ?? '') === $mod)>{{ $mod }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Permiso / Evento</label>
                            <input type="text" id="filter_permiso" class="kt-input w-full" placeholder="ej. users.update" value="{{ $filters['permiso'] ?? '' }}">
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Canal</label>
                            <select id="filter_canal"
                                    class="kt-select"
                                    data-kt-select="true"
                                    data-placeholder="Todos los canales"
                                    data-kt-select-placeholder="Todos los canales"
                                    data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'>
                                <option value="">Todos los canales</option>
                                @foreach($channels as $ch)
                                    <option value="{{ $ch }}" @selected(($filters['canal'] ?? '') === $ch)>{{ $ch }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Dirección IP</label>
                            <input type="text" id="filter_ip" class="kt-input w-full" placeholder="192.168.1.50" value="{{ $filters['ip'] ?? '' }}">
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Legal Hold</label>
                            <select id="filter_legal_hold"
                                    class="kt-select"
                                    data-kt-select="true"
                                    data-placeholder="Todos"
                                    data-kt-select-placeholder="Todos"
                                    data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'>
                                <option value="">Todos</option>
                                <option value="1" @selected(($filters['legal_hold'] ?? '') === '1')>Solo bajo Legal Hold</option>
                                <option value="0" @selected(($filters['legal_hold'] ?? '') === '0')>Sin Legal Hold</option>
                            </select>
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Desde</label>
                            <input type="date" id="filter_date_from" class="kt-input w-full" value="{{ $filters['date_from'] ?? '' }}">
                        </div>
                        <div class="flex flex-col gap-2">
                            <label class="text-xs font-medium text-secondary-foreground">Hasta</label>
                            <input type="date" id="filter_date_to" class="kt-input w-full" value="{{ $filters['date_to'] ?? '' }}">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 mt-5 pt-4" style="border-top: 1px solid #dbdfe9;">
                        <div class="text-xs text-secondary-foreground">
                            @if($preselectedUser)
                                Filtrado por usuario: <strong class="text-mono">{{ $preselectedUser->usuario }}</strong> (ID #{{ $preselectedUser->id }})
                            @else
                                Toda inspección de detalle o exportación queda auditada automáticamente.
                            @endif
                        </div>
                        <div class="flex items-center gap-2.5">
                            <button type="button" id="btn_clear_filters" class="kt-btn kt-btn-sm kt-btn-outline">Limpiar</button>
                            <button type="button" id="btn_apply_filters" class="kt-btn kt-btn-sm kt-btn-primary">
                                <i class="ki-filled ki-filter"></i> Aplicar Filtros
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Tarjeta 2: Grilla KTDataTable Server-Side --}}
            <div class="kt-card kt-card-grid min-w-full">
                <div class="kt-card-header flex-wrap gap-3 py-4" style="height: auto; min-height: 4.5rem;">
                    <div class="flex items-center gap-2">
                        <i class="ki-filled ki-document text-base text-primary"></i>
                        <h3 class="kt-card-title text-sm">Registros Forenses</h3>
                    </div>
                    <div class="flex flex-wrap gap-2 lg:gap-4 py-1 w-full sm:w-auto">
                        <label class="kt-input w-full sm:w-72">
                            <i class="ki-filled ki-magnifier"></i>
                            <input
                                data-kt-datatable-search="#kt_datatable_audit"
                                placeholder="Buscar usuario, permiso, URL, IP o correlation_id..."
                                type="text"
                                value=""
                            />
                        </label>
                    </div>
                </div>
                <div class="kt-card-content">
                    <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_audit">
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
                                <thead>
                                    <tr>
                                        <th class="px-5 py-3.5 min-w-[165px]" data-kt-datatable-column="date" data-adaptive-mobile="subtitulo" data-adaptive-title="Fecha">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Fecha</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[140px]" data-kt-datatable-column="usuario" data-adaptive-mobile="subtitulo" data-adaptive-title="Usuario / IP">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Usuario / IP</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[140px]" data-kt-datatable-column="modulo" data-adaptive-mobile="detalle" data-adaptive-title="Módulo / Canal">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Módulo / Canal</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[170px]" data-kt-datatable-column="permiso" data-adaptive-mobile="principal" data-adaptive-title="Permiso / Evento">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Permiso / Evento</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[230px]" data-kt-datatable-column="details" data-adaptive-mobile="detalle" data-adaptive-title="Método / URL">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Método / URL</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[130px]" data-kt-datatable-column="status" data-adaptive-mobile="detalle" data-adaptive-title="Estado / Forense">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Estado / Forense</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[140px]" data-kt-datatable-column="actions" data-adaptive-mobile="detalle" data-adaptive-title="Inspección">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Inspección</span></span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="text-secondary-foreground"></tbody>
                            </table>
                        </div>
                        <div class="kt-card-footer justify-center md:justify-between flex-col md:flex-row gap-5 text-secondary-foreground text-sm font-medium py-4">
                            <div class="flex items-center gap-2 order-2 md:order-1">
                                Mostrar
                                <select class="kt-select w-16" data-kt-datatable-size="true" data-kt-select="" name="perpage"></select>
                                por página
                            </div>
                            <div class="flex items-center gap-4 order-1 md:order-2">
                                <span data-kt-datatable-info="true"></span>
                                <div class="kt-datatable-pagination" data-kt-datatable-pagination="true"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        .json_code {
            width: 100%;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
            padding: 14px;
            font-family: 'Consolas', 'Monaco', monospace;
            font-size: 12.5px;
            background-color: #f9fafb;
            color: #1e293b;
            border-radius: 6px;
            border: 1px solid #dbdfe9;
            max-height: 280px;
            overflow-y: auto;
        }
        #modal_payload .kt-modal-content {
            width: 50%;
            max-width: 440px;
            min-width: 320px;
        }
        @media (max-width: 768px) {
            #modal_payload .kt-modal-content {
                width: 92%;
                max-width: 400px;
            }
        }
    </style>

    {{-- Modal de Inspección Rápida (acotada al 50% / máx. 440px) --}}
    <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_payload">
        <div class="kt-modal-content" style="width: 50%; max-width: 440px; min-width: 320px;">
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Inspector Rápido de Evento</h3>
                <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body max-h-[440px] overflow-y-auto grid gap-4">
                <div id="modal_meta_bar" class="flex flex-wrap gap-2 text-xs"></div>
                <div id="modal_diff_section" class="hidden">
                    <h4 class="text-xs font-semibold uppercase text-secondary-foreground mb-2">Comparador Antes vs. Después</h4>
                    <div class="overflow-x-auto rounded-lg" style="border: 1px solid #dbdfe9;">
                        <table class="w-full text-xs text-left">
                            <thead class="bg-accent/50 text-secondary-foreground">
                                <tr>
                                    <th class="p-2.5">Campo</th>
                                    <th class="p-2.5">Anterior</th>
                                    <th class="p-2.5">Nuevo</th>
                                </tr>
                            </thead>
                            <tbody id="modal_diff_body"></tbody>
                        </table>
                    </div>
                </div>
                <div>
                    <h4 class="text-xs font-semibold uppercase text-secondary-foreground mb-2">Payload Sanitizado</h4>
                    <pre class="json_code" id="json_content"></pre>
                </div>
            </div>
            <div class="kt-modal-footer gap-2.5 justify-between">
                <a id="modal_full_link" href="#" class="kt-btn kt-btn-primary kt-btn-sm">
                    <i class="ki-filled ki-eye"></i> Inspector Completo
                </a>
                <button type="button" class="kt-btn kt-btn-secondary kt-btn-sm" data-kt-modal-dismiss="true">Cerrar</button>
            </div>
        </div>
    </div>

    <div id="audit-config"
         class="hidden"
         data-api-url="{{ route('admin.auditoria.api.data') }}"
         data-export-url="{{ route('admin.auditoria.bitacora.export') }}"
         data-inspect-url-template="{{ route('admin.auditoria.show.json', '__ID__') }}"
         data-preselected-user-id="{{ $preselectedUser?->id ?? '' }}"
    ></div>

    @push('scripts')
        @vite('resources/js/admin/audit.js')
    @endpush
@endsection
