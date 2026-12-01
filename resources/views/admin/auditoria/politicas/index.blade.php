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

            <div class="flex items-center gap-2.5">
                @can('audit.view')
                    <a href="{{ route('admin.auditoria.dashboard') }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-chart-simple-2"></i> Tablero
                    </a>
                @endcan
                <a href="{{ route('admin.auditoria.politicas.create', $filterPermissionSlug !== '' ? ['permission_slug' => $filterPermissionSlug] : []) }}" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-plus-circle"></i> Nueva Política
                </a>
            </div>
        </div>
    </div>

    <div class="kt-container-fixed">
        @if($filterPermissionSlug !== '')
            <div class="mb-4 flex items-center justify-between rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                <div>
                    Prefiltrado para el permiso RBAC: <code class="font-bold">{{ $filterPermissionSlug }}</code>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.auditoria.politicas.create', ['permission_slug' => $filterPermissionSlug]) }}" class="kt-btn kt-btn-xs kt-btn-primary">
                        Crear política para {{ $filterPermissionSlug }}
                    </a>
                    <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-xs kt-btn-outline">Ver todas</a>
                </div>
            </div>
        @endif

        <div class="kt-card kt-card-grid min-w-full">
            <div class="kt-card-header flex-wrap gap-3">
                <h3 class="kt-card-title text-sm">Políticas Registradas</h3>
                <div class="flex flex-wrap items-center gap-2.5">
                    <select id="policy_filter_scope" class="kt-select w-40">
                        <option value="">Todos los alcances</option>
                        @foreach($scopes as $scope)
                            <option value="{{ $scope->value }}">{{ $scope->label() }}</option>
                        @endforeach
                    </select>
                    <select id="policy_filter_mode" class="kt-select w-44">
                        <option value="">Todos los modos</option>
                        @foreach($captureModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                        @endforeach
                    </select>
                    <label class="kt-input">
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
                <div data-kt-datatable="true" data-kt-datatable-state-save="false" id="kt_datatable_audit_policies">
                    <div class="kt-scrollable-x-auto">
                        <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
                            <thead>
                                <tr>
                                    <th class="p-4 min-w-[200px]" data-kt-datatable-column="name">
                                        <span class="kt-table-col"><span class="kt-table-col-label">Política</span><span class="kt-table-col-sort"></span></span>
                                    </th>
                                    <th class="p-4 min-w-[140px]" data-kt-datatable-column="scope_type">
                                        <span class="kt-table-col"><span class="kt-table-col-label">Alcance / Objetivo</span><span class="kt-table-col-sort"></span></span>
                                    </th>
                                    <th class="p-4 min-w-[150px]" data-kt-datatable-column="capture_mode">
                                        <span class="kt-table-col"><span class="kt-table-col-label">Modo de Captura</span><span class="kt-table-col-sort"></span></span>
                                    </th>
                                    <th class="p-4 min-w-[120px]" data-kt-datatable-column="sampling_rate">
                                        <span class="kt-table-col"><span class="kt-table-col-label">Muestreo / Retención</span><span class="kt-table-col-sort"></span></span>
                                    </th>
                                    <th class="p-4 min-w-[110px]" data-kt-datatable-column="is_active">
                                        <span class="kt-table-col"><span class="kt-table-col-label">Estado</span><span class="kt-table-col-sort"></span></span>
                                    </th>
                                    <th class="p-4 min-w-[140px]" data-kt-datatable-column="actions">
                                        <span class="kt-table-col"><span class="kt-table-col-label">Acciones</span></span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-600"></tbody>
                        </table>
                    </div>
                    <div class="kt-card-footer justify-center md:justify-between flex-col md:flex-row gap-5 text-secondary-foreground text-sm font-medium">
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
