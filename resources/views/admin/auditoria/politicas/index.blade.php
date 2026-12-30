@extends('layouts.backend.base')

@section('content')
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <h1 class="text-xl font-medium leading-none text-mono">
                    Gestor de Políticas de Auditoría
                </h1>
                <span class="text-sm text-secondary-foreground">
                    Reglas dinámicas cacheadas en Redis (<code>Cache::tags(['audit_policies'])</code>) por permiso, módulo, evento o global
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @can('audit.view')
                    <a href="{{ route('admin.auditoria.dashboard') }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-chart-simple-2 text-base"></i> Tablero
                    </a>
                @endcan
                <a href="{{ route('admin.auditoria.politicas.create', $filterPermissionSlug !== '' ? ['permission_slug' => $filterPermissionSlug] : []) }}" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-plus-circle text-base"></i> Nueva Política
                </a>
            </div>
        </div>
    </div>

    <div class="kt-container-fixed pb-10">
        <div class="grid gap-5 lg:gap-7.5">
            @if($filterPermissionSlug !== '')
                <div class="kt-card border border-border bg-accent/40">
                    <div class="kt-card-content px-5 py-4 flex flex-wrap items-center justify-between gap-4">
                        <div class="flex items-center gap-2.5 text-sm text-foreground">
                            <span class="inline-flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-filter text-base"></i>
                            </span>
                            <span>
                                Prefiltrado para el permiso RBAC:
                                <code class="px-2 py-0.5 rounded bg-background border border-border font-semibold text-primary">{{ $filterPermissionSlug }}</code>
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.auditoria.politicas.create', ['permission_slug' => $filterPermissionSlug]) }}" class="kt-btn kt-btn-sm kt-btn-primary">
                                <i class="ki-filled ki-plus-circle text-sm"></i> Crear política para {{ $filterPermissionSlug }}
                            </a>
                            <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-sm kt-btn-outline">
                                Ver todas
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            <div class="kt-card kt-card-grid min-w-full">
                <div class="kt-card-header flex-wrap xl:flex-nowrap gap-4 py-4" style="height: auto; min-height: 4.5rem;">
                    <div class="flex items-center gap-2.5 shrink-0">
                        <i class="ki-filled ki-setting-2 text-lg text-primary"></i>
                        <h3 class="kt-card-title text-sm whitespace-nowrap">Políticas Registradas</h3>
                    </div>
                    <div class="flex flex-wrap md:flex-nowrap items-center gap-3 py-1 w-auto">
                        <div class="w-48 shrink-0">
                            <select id="policy_filter_scope"
                                    class="kt-select"
                                    data-kt-select="true"
                                    data-placeholder="Todos los alcances"
                                    data-kt-select-placeholder="Todos los alcances"
                                    data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'>
                                <option value="">Todos los alcances</option>
                                @foreach($scopes as $scope)
                                    <option value="{{ $scope->value }}">{{ $scope->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-48 shrink-0">
                            <select id="policy_filter_mode"
                                    class="kt-select"
                                    data-kt-select="true"
                                    data-placeholder="Todos los modos"
                                    data-kt-select-placeholder="Todos los modos"
                                    data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'>
                                <option value="">Todos los modos</option>
                                @foreach($captureModes as $mode)
                                    <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <label class="kt-input w-56 shrink-0">
                            <i class="ki-filled ki-magnifier"></i>
                            <input
                                data-kt-datatable-search="#kt_datatable_audit_policies"
                                placeholder="Buscar política, permiso, módulo..."
                                type="text"
                                value="{{ $filterPermissionSlug }}"
                            />
                        </label>
                    </div>
                </div>

                <div class="kt-card-content">
                    <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_audit_policies">
                        <div class="kt-scrollable-x-auto">
                            <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
                                <thead>
                                    <tr>
                                        <th class="px-5 py-3.5 min-w-[200px]" data-kt-datatable-column="name" data-adaptive-mobile="principal" data-adaptive-title="Política">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Política</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[160px]" data-kt-datatable-column="scope_type" data-adaptive-mobile="subtitulo" data-adaptive-title="Alcance / Objetivo">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Alcance / Objetivo</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[160px]" data-kt-datatable-column="capture_mode" data-adaptive-mobile="detalle" data-adaptive-title="Modo de Captura">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Modo de Captura</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[140px]" data-kt-datatable-column="sampling_rate" data-adaptive-mobile="detalle" data-adaptive-title="Muestreo / Retención">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Muestreo / Retención</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[110px]" data-kt-datatable-column="is_active" data-adaptive-mobile="detalle" data-adaptive-title="Estado">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Estado</span><span class="kt-table-col-sort"></span></span>
                                        </th>
                                        <th class="px-5 py-3.5 min-w-[130px]" data-kt-datatable-column="actions" data-adaptive-mobile="acciones" data-adaptive-title="Acciones">
                                            <span class="kt-table-col"><span class="kt-table-col-label">Acciones</span></span>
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

    <form id="delete_policy_form" action="" method="POST" class="hidden">
        @csrf
        @method('DELETE')
    </form>

    <div id="audit-policies-config"
         class="hidden"
         data-api-url="{{ route('admin.auditoria.politicas.data') }}"
         data-permission-slug="{{ $filterPermissionSlug }}"
         data-csrf-token="{{ csrf_token() }}"
    ></div>

    @push('scripts')
        @vite('resources/js/admin/audit-policies.js')
    @endpush
@endsection
