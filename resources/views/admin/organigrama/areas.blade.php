@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center justify-between gap-4 pb-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold leading-none text-mono">
                Áreas / Unidades Organizacionales
            </h1>
            <p class="text-sm text-secondary-foreground">
                Administración de unidades, jerarquía, niveles y tipos de unidad del organigrama.
            </p>
        </div>
        <div class="flex items-center gap-2.5">
            <a href="{{ route('admin.organigrama.index') }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-abstract-26"></i>
                Ver diagrama
            </a>
            @can('catalogos.view')
            <a href="{{ route('admin.catalogos.index', $grupoTipoUnidadId ? ['parent_id' => $grupoTipoUnidadId] : []) }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-category"></i>
                Tipos de unidad (Catálogos)
            </a>
            @endcan
            @if(empty($ssoOrganigramaSync))
            <button type="button" class="kt-btn kt-btn-primary kt-btn-icon kt-btn-sm" title="Nueva Área" aria-label="Nueva Área" onclick="window.openAreaModal()">
                <i class="ki-filled ki-plus"></i>
            </button>
            @endif
        </div>
    </div>

    @include('admin.organigrama.partials.sso-readonly-banner', ['ssoOrganigramaSync' => $ssoOrganigramaSync ?? false, 'versionVigente' => $versionVigente ?? null])

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-green-300 bg-green-50 dark:bg-green-950/30 px-4 py-3 text-sm text-green-800 dark:text-green-200">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 dark:bg-red-950/30 px-4 py-3 text-sm text-red-800 dark:text-red-200">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 dark:bg-red-950/30 px-4 py-3 text-sm text-red-800 dark:text-red-200">
            <ul class="list-disc ps-5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
        </div>
    @endif

    @if(empty($ssoOrganigramaSync) && $requierePassword)
        <div class="mb-5 rounded-lg px-4 py-3 text-sm" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
            <strong>Verificación activa:</strong> Existe una versión definitiva (v{{ $versionVigente?->numero_version }}). Toda modificación exige confirmar tu contraseña y se aplicará sobre un borrador editable.
        </div>
    @endif

    <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex items-center justify-between gap-3">
            <h3 class="kt-card-title text-base">Listado de Áreas</h3>
            <label class="kt-input shrink-0" style="width: 200px;">
                <i class="ki-filled ki-magnifier"></i>
                <input data-kt-datatable-search="#kt_datatable_areas" placeholder="Buscar..." type="text" value=""/>
            </label>
        </div>
        <div class="kt-card-content">
            <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_areas">
                <div class="kt-scrollable-x-auto">
                    <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
                        <thead>
                            <tr>
                                <th class="p-4" data-kt-datatable-column="codigo" data-adaptive-mobile="subtitulo" data-adaptive-title="Código">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Código</span><span class="kt-table-col-sort"></span></span>
                                </th>
                                <th class="p-4 min-w-[200px]" data-kt-datatable-column="nombre" data-adaptive-mobile="principal" data-adaptive-title="Nombre">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Nombre</span><span class="kt-table-col-sort"></span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="dependencia_nombre" data-adaptive-mobile="detalle" data-adaptive-title="Dependencia">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Dependencia</span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="area_padre_nombre" data-adaptive-mobile="detalle" data-adaptive-title="Área padre">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Área padre</span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="tipo_unidad_etiqueta" data-adaptive-mobile="detalle" data-adaptive-title="Tipo">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Tipo</span></span>
                                </th>
                                <th class="p-4 w-28" data-kt-datatable-column="nivel_jerarquico" data-adaptive-mobile="detalle" data-adaptive-title="Nivel">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Nivel</span><span class="kt-table-col-sort"></span></span>
                                </th>
                                <th class="p-4 text-end" data-kt-datatable-column="actions" data-adaptive-mobile="acciones" data-adaptive-title="Acciones">
                                    <span class="kt-table-col justify-end"><span class="kt-table-col-label">Acciones</span></span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="text-secondary-foreground"></tbody>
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

@if(empty($ssoOrganigramaSync))
{{-- MODAL: ALTA / EDICIÓN DE ÁREA --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_area">
    <div class="kt-modal-content max-w-[600px] w-full">
        <form id="form_area" method="POST" action="{{ route('admin.organigrama.areas.unidades.store') }}">
            @csrf
            <input type="hidden" name="_method" id="area_form_method" value="POST">
            <div class="kt-modal-header">
                <h3 class="kt-modal-title" id="modal_area_title">Nueva Área / Unidad</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Código *</label>
                        <input type="text" name="codigo" id="area_codigo" class="kt-input w-full" placeholder="Ej. AREA-01" required>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Siglas</label>
                        <input type="text" name="siglas" id="area_siglas" class="kt-input w-full" placeholder="Ej. DG">
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Estado *</label>
                        <select name="activo" id="area_activo" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Estado..."
                                data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[200px]"}'
                                required>
                            <option value="1">Activa</option>
                            <option value="0">Inactiva</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="kt-form-label mb-1">Nombre del área *</label>
                    <input type="text" name="nombre" id="area_nombre" class="kt-input w-full" placeholder="Ej. Dirección General" required>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Dependencia *</label>
                        <select name="dependencia_id" id="area_dependencia_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Seleccionar dependencia..."
                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar dependencia...", "optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'
                                required>
                            <option value="">Seleccionar...</option>
                            @foreach($dependencias as $dep)
                                <option value="{{ $dep->id }}">{{ $dep->siglas ? "{$dep->siglas} - " : '' }}{{ $dep->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Área padre (Jefe directo)</label>
                        <select name="area_padre_id" id="area_padre_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Ninguna (Raíz)"
                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar área padre...", "optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'>
                            <option value="">Ninguna (Raíz)</option>
                            @foreach($areas as $ar)
                                <option value="{{ $ar->id }}">N{{ $ar->nivel_jerarquico }} · {{ $ar->codigo }} - {{ $ar->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Tipo de unidad *</label>
                        <select name="tipo_unidad_id" id="area_tipo_unidad_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Tipo..."
                                data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'
                                required>
                            <option value="">Seleccionar...</option>
                            @foreach($tiposUnidad as $tu)
                                <option value="{{ $tu->id }}">{{ $tu->etiqueta }} ({{ $tu->valor === 'staff' ? 'Staff' : 'Normal' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Nivel jerárquico *</label>
                        <select name="nivel_jerarquico" id="area_nivel_jerarquico" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Nivel..."
                                data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'
                                required>
                            @for($lvl = 1; $lvl <= 10; $lvl++)
                                <option value="{{ $lvl }}">Nivel {{ $lvl }}</option>
                            @endfor
                        </select>
                    </div>
                </div>

                @if(empty($ssoOrganigramaSync) && $requierePassword)
                <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                    <label class="kt-form-label mb-1" style="color: #713f12;">Contraseña actual *</label>
                    <input type="password" name="password" id="area_password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password" required>
                </div>
                @endif
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-primary">Guardar en borrador</button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL: CONFIRMACIÓN DE ELIMINACIÓN --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_delete_confirm">
    <div class="kt-modal-content max-w-[460px] w-full">
        <form id="form_delete_generic" method="POST" action="">
            @csrf
            @method('DELETE')
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Confirmar eliminación</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <p class="text-sm text-secondary-foreground" id="delete_confirm_message">¿Estás seguro de que deseas eliminar este registro?</p>
                @if(empty($ssoOrganigramaSync) && $requierePassword)
                <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                    <label class="kt-form-label mb-1" style="color: #713f12;">Contraseña actual *</label>
                    <input type="password" name="password" id="delete_password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password" required>
                </div>
                @endif
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-destructive">Eliminar</button>
            </div>
        </form>
    </div>
</div>
@endif

<div id="org-areas-config"
     data-read-only="{{ !empty($ssoOrganigramaSync) ? '1' : '0' }}"
     data-area-api="{{ route('admin.organigrama.areas.unidades.data') }}"
     data-area-store="{{ route('admin.organigrama.areas.unidades.store') }}"
     data-area-update="{{ route('admin.organigrama.areas.unidades.update', 0) }}"
     data-area-destroy="{{ route('admin.organigrama.areas.unidades.destroy', 0) }}"
></div>

@push('scripts')
    @vite('resources/js/admin/organigrama-areas.js')
@endpush
@endsection
