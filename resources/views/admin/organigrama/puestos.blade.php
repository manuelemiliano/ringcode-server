@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center justify-between gap-4 pb-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold leading-none text-mono">
                Puestos y Cargos
            </h1>
            <p class="text-sm text-secondary-foreground">
                Catálogo estructurado de puestos y cargos asignables a las unidades del organigrama.
            </p>
        </div>
        <div class="flex items-center gap-2.5">
            <a href="{{ route('admin.organigrama.index') }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-abstract-26"></i>
                Ver diagrama
            </a>
            @if(empty($ssoOrganigramaSync))
            <button type="button" class="kt-btn kt-btn-primary kt-btn-icon kt-btn-sm" title="Nuevo Puesto / Cargo" aria-label="Nuevo Puesto / Cargo" onclick="window.openPuestoModal()">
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

    <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex items-center justify-between gap-3">
            <h3 class="kt-card-title text-base">Listado de Puestos y Cargos</h3>
            <label class="kt-input shrink-0" style="width: 200px;">
                <i class="ki-filled ki-magnifier"></i>
                <input data-kt-datatable-search="#kt_datatable_puestos" placeholder="Buscar..." type="text" value=""/>
            </label>
        </div>
        <div class="kt-card-content">
            <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_puestos">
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
                                <th class="p-4 w-32" data-kt-datatable-column="nivel_sugerido" data-adaptive-mobile="detalle" data-adaptive-title="Nivel">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Nivel sugerido</span><span class="kt-table-col-sort"></span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="descripcion" data-adaptive-mobile="detalle" data-adaptive-title="Descripción">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Descripción</span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="activo" data-adaptive-mobile="detalle" data-adaptive-title="Estado">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Estado</span><span class="kt-table-col-sort"></span></span>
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
{{-- MODAL: ALTA / EDICIÓN DE PUESTO O CARGO --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_puesto">
    <div class="kt-modal-content max-w-[600px] w-full">
        <form id="form_puesto" method="POST" action="{{ route('admin.organigrama.areas.puestos.store') }}">
            @csrf
            <input type="hidden" name="_method" id="puesto_form_method" value="POST">
            <div class="kt-modal-header">
                <h3 class="kt-modal-title" id="modal_puesto_title">Nuevo Puesto / Cargo</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Código *</label>
                        <input type="text" name="codigo" id="puesto_codigo" class="kt-input w-full" placeholder="Ej. DIR-AREA" required>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Nivel sugerido *</label>
                        <select name="nivel_sugerido" id="puesto_nivel_sugerido" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Nivel..."
                                data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'
                                required>
                            @for($lvl = 1; $lvl <= 10; $lvl++)
                                <option value="{{ $lvl }}">Nivel {{ $lvl }}</option>
                            @endfor
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Estado *</label>
                        <select name="activo" id="puesto_activo" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Estado..."
                                data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'
                                required>
                            <option value="1">Activo</option>
                            <option value="0">Inactivo</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="kt-form-label mb-1">Nombre del puesto o cargo *</label>
                    <input type="text" name="nombre" id="puesto_nombre" class="kt-input w-full" placeholder="Ej. Director(a) de Área" required>
                </div>

                <div>
                    <label class="kt-form-label mb-1">Descripción</label>
                    <textarea name="descripcion" id="puesto_descripcion" rows="2" class="kt-input w-full" placeholder="Responsabilidades generales del puesto..."></textarea>
                </div>
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-primary">Guardar</button>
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
            <div class="kt-modal-body">
                <p class="text-sm text-secondary-foreground" id="delete_confirm_message">¿Estás seguro de que deseas eliminar este registro?</p>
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
     data-puesto-api="{{ route('admin.organigrama.areas.puestos.data') }}"
     data-puesto-store="{{ route('admin.organigrama.areas.puestos.store') }}"
     data-puesto-update="{{ route('admin.organigrama.areas.puestos.update', 0) }}"
     data-puesto-destroy="{{ route('admin.organigrama.areas.puestos.destroy', 0) }}"
></div>

@push('scripts')
    @vite('resources/js/admin/organigrama-areas.js')
@endpush
@endsection
