@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center justify-between gap-4 pb-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold leading-none text-mono">
                Asignaciones de Usuarios
            </h1>
            <p class="text-sm text-secondary-foreground">
                Adscripción de usuarios a áreas y cargos, con trazabilidad histórica de titulares y trayectoria.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            @if($versionReferencia)
                <span class="kt-badge kt-badge-outline kt-badge-primary">
                    v{{ $versionReferencia->numero_version }} ({{ $versionReferencia->estado }})
                </span>
            @endif
            <label class="kt-btn kt-btn-outline kt-btn-sm flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" id="toggle_historial_asignaciones" class="kt-switch kt-switch-sm">
                <span>Ver historial completo</span>
            </label>
            <a href="{{ route('admin.organigrama.index') }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-abstract-26"></i>
                Ver diagrama
            </a>
            @if(empty($ssoOrganigramaSync))
            <button type="button" class="kt-btn kt-btn-outline kt-btn-sm" onclick="window.openIntercambioTitularesModal()" title="Intercambiar titulares entre dos áreas de forma atómica">
                <i class="ki-filled ki-arrow-mix"></i>
                Intercambiar titulares
            </button>
            <button type="button" class="kt-btn kt-btn-primary kt-btn-icon kt-btn-sm" title="Nueva Adscripción" aria-label="Nueva Adscripción" onclick="window.openAsignacionModal()">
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

    @if(empty($ssoOrganigramaSync))
    {{-- Banner del modo de gobierno de asignaciones (Opción C configurable) --}}
    <div class="mb-4 rounded-lg px-4 py-3 text-sm flex flex-wrap items-center justify-between gap-3"
         style="{{ $asignacionesEnVivo ? 'background-color: #e0f2fe; border: 1px solid #7dd3fc; color: #0c4a6e;' : 'background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;' }}">
        <div>
            @if($asignacionesEnVivo)
                <strong>Modo Flexible activo:</strong> El Acta PDF solo se exige para cambios estructurales. Los cambios de personal se aplican <strong>en vivo</strong> sobre la estructura vigente y se reflejan de inmediato en el diagrama.
            @else
                <strong>Modo Estricto activo:</strong> Cada cambio de área o adscripción tras existir versión definitiva exige adjuntar el <strong>documento PDF que lo avale</strong> (ej. Nombramiento) y se registra en borrador.
            @endif
        </div>
        @can('system.config')
        <button type="button" class="kt-btn kt-btn-outline kt-btn-sm shrink-0" onclick="window.openModoAsignacionesModal()">
            <i class="ki-filled ki-setting-2"></i>
            Cambiar modo
        </button>
        @endcan
    </div>

    @if($requierePassword && ! $asignacionesEnVivo)
        <div class="mb-5 rounded-lg px-4 py-3 text-sm" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
            <strong>Verificación activa:</strong> Existe una versión definitiva (v{{ $versionVigente?->numero_version }}). Toda alta, modificación o baja lógica exige confirmar tu contraseña.
        </div>
    @endif
    @endif

    <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-header flex items-center justify-between gap-3">
            <h3 class="kt-card-title text-base">Adscripciones e Historial</h3>
            <label class="kt-input shrink-0" style="width: 200px;">
                <i class="ki-filled ki-magnifier"></i>
                <input data-kt-datatable-search="#kt_datatable_asignaciones" placeholder="Buscar..." type="text" value=""/>
            </label>
        </div>
        <div class="kt-card-content">
            <div data-kt-datatable="true" data-kt-datatable-state-save="false" data-adaptive-table="true" id="kt_datatable_asignaciones">
                <div class="kt-scrollable-x-auto">
                    <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
                        <thead>
                            <tr>
                                <th class="p-4 min-w-[180px]" data-kt-datatable-column="area_nombre" data-adaptive-mobile="subtitulo" data-adaptive-title="Área">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Área</span></span>
                                </th>
                                <th class="p-4 min-w-[200px]" data-kt-datatable-column="usuario_nombre" data-adaptive-mobile="principal" data-adaptive-title="Usuario">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Usuario</span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="puesto_nombre" data-adaptive-mobile="detalle" data-adaptive-title="Puesto">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Puesto / Cargo</span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="es_titular" data-adaptive-mobile="detalle" data-adaptive-title="Rol">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Rol en área</span><span class="kt-table-col-sort"></span></span>
                                </th>
                                <th class="p-4" data-kt-datatable-column="fecha_inicio" data-adaptive-mobile="detalle" data-adaptive-title="Vigencia">
                                    <span class="kt-table-col"><span class="kt-table-col-label">Vigencia</span><span class="kt-table-col-sort"></span></span>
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
{{-- MODAL: ALTA / EDICIÓN DE ADSCRIPCIÓN --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_asignacion">
    <div class="kt-modal-content max-w-[600px] w-full">
        <form id="form_asignacion" method="POST" action="{{ route('admin.organigrama.areas.asignaciones.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="_method" id="asig_form_method" value="POST">
            <div class="kt-modal-header">
                <h3 class="kt-modal-title" id="modal_asig_title">Nueva Adscripción de Usuario</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Área *</label>
                        <select name="area_id" id="asig_area_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Seleccionar área..."
                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar área...", "optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'
                                required>
                            <option value="">Seleccionar área...</option>
                            @foreach($areas as $ar)
                                <option value="{{ $ar->id }}">{{ $ar->codigo }} - {{ $ar->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Usuario del sistema *</label>
                        <select name="usuario_id" id="asig_usuario_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Seleccionar usuario..."
                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar usuario...", "optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'
                                required>
                            <option value="">Seleccionar usuario...</option>
                            @foreach($usuarios as $usr)
                                <option value="{{ $usr->id }}">{{ trim("{$usr->nombres} {$usr->apellido_paterno} {$usr->apellido_materno}") }} ({{ $usr->correo }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Puesto / Cargo *</label>
                        <select name="puesto_cargo_id" id="asig_puesto_cargo_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Puesto..."
                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar puesto...", "optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'
                                required>
                            <option value="">Seleccionar...</option>
                            @foreach($puestos as $puesto)
                                <option value="{{ $puesto->id }}">{{ $puesto->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Rol en área *</label>
                        <select name="es_titular" id="asig_es_titular" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Rol..."
                                data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[200px]"}'
                                required>
                            <option value="0">Adscrito</option>
                            <option value="1">Titular del área</option>
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Estado *</label>
                        <select name="activo" id="asig_activo" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Estado..."
                                data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[200px]"}'
                                required>
                            <option value="1">Activa</option>
                            <option value="0">Inactiva</option>
                        </select>
                    </div>
                </div>

                <div id="encargado_despacho_notice" class="hidden rounded-lg px-3.5 py-3 text-xs flex flex-col gap-2" style="background-color: #e0f2fe; border: 1px solid #7dd3fc; color: #0c4a6e;">
                    <div class="font-semibold flex items-center gap-1.5">
                        <i class="ki-filled ki-information-2 text-sm"></i>
                        <span id="encargado_despacho_texto">Este usuario ya es titular en otra área.</span>
                    </div>
                    <div class="flex flex-col gap-1 ps-1">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="radio" name="cerrar_titularidad_anterior" value="0" class="kt-radio" checked>
                            <span><strong>Encargado de despacho:</strong> mantener ambas titularidades activas simultáneamente.</span>
                        </label>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="radio" name="cerrar_titularidad_anterior" value="1" class="kt-radio">
                            <span><strong>Traslado definitivo:</strong> cerrar su titularidad anterior con fecha de hoy.</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Fecha inicio</label>
                        <input type="date" name="fecha_inicio" id="asig_fecha_inicio" value="{{ now()->toDateString() }}" class="kt-input w-full">
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Fecha fin (opcional)</label>
                        <input type="date" name="fecha_fin" id="asig_fecha_fin" class="kt-input w-full">
                    </div>
                </div>

                {{-- Documento que avala el cambio (Nombramiento / Oficio PDF en S3) --}}
                <div class="border-t border-border pt-3 flex flex-col gap-3">
                    <div class="text-xs font-semibold text-mono">
                        Documento que avala el cambio / Nombramiento (PDF)
                        @if($requiereNombramiento)
                            <span class="kt-badge kt-badge-warning kt-badge-sm ms-1">Obligatorio (Modo Estricto)</span>
                        @else
                            <span class="kt-badge kt-badge-secondary kt-badge-sm ms-1">Opcional</span>
                        @endif
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="kt-form-label mb-1">Número / Folio {{ $requiereNombramiento ? '*' : '' }}</label>
                            <input type="text" name="documento_numero" id="asig_documento_numero" class="kt-input w-full" placeholder="Ej. NOMB-2026-045" @required($requiereNombramiento)>
                        </div>
                        <div>
                            <label class="kt-form-label mb-1">Fecha del documento</label>
                            <input type="date" name="documento_fecha" id="asig_documento_fecha" value="{{ now()->toDateString() }}" class="kt-input w-full">
                        </div>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Archivo PDF del nombramiento / oficio {{ $requiereNombramiento ? '*' : '(opcional)' }}</label>
                        <input type="file" name="documento_pdf" id="asig_documento_pdf" accept="application/pdf" class="kt-input w-full" @required($requiereNombramiento)>
                    </div>
                </div>

                @if($requierePassword)
                <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                    <label class="kt-form-label mb-1" style="color: #713f12;">Contraseña actual *</label>
                    <input type="password" name="password" id="asig_password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password" required>
                </div>
                @endif
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-primary">Guardar adscripción</button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL: INTERCAMBIO ATÓMICO (ENROQUE) DE TITULARES --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_intercambio_titulares">
    <div class="kt-modal-content max-w-[600px] w-full">
        <form method="POST" action="{{ route('admin.organigrama.areas.asignaciones.swap') }}" enctype="multipart/form-data">
            @csrf
            <div class="kt-modal-header">
                <h3 class="kt-modal-title flex items-center gap-2">
                    <i class="ki-filled ki-arrow-mix text-primary"></i>
                    Intercambiar titulares (Enroque)
                </h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <div class="rounded-lg px-3.5 py-2.5 text-xs" style="background-color: #e0f2fe; border: 1px solid #7dd3fc; color: #0c4a6e;">
                    El intercambio se ejecuta en una sola transacción: cierra ambas titularidades actuales con fecha de hoy y asigna al titular de cada área en la contraparte sin dejar áreas vacantes ni dobles titularidades intermedias.
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="kt-form-label mb-1">Área A *</label>
                        <select name="area_a_id" id="swap_area_a_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Seleccionar Área A..."
                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar área...", "optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'
                                required>
                            <option value="">Seleccionar Área A...</option>
                            @foreach($areasConTitular as $ac)
                                <option value="{{ $ac['area_id'] }}">{{ $ac['area_label'] }} ({{ $ac['titular_nombre'] }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Área B *</label>
                        <select name="area_b_id" id="swap_area_b_id" class="kt-select w-full"
                                data-kt-select="true"
                                data-kt-select-placeholder="Seleccionar Área B..."
                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar área...", "optionsClass": "kt-scrollable overflow-auto max-h-[240px]"}'
                                required>
                            <option value="">Seleccionar Área B...</option>
                            @foreach($areasConTitular as $ac)
                                <option value="{{ $ac['area_id'] }}">{{ $ac['area_label'] }} ({{ $ac['titular_nombre'] }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="border-t border-border pt-3 flex flex-col gap-3">
                    <div class="text-xs font-semibold text-mono">
                        Documento que avala el intercambio (PDF)
                        @if($requiereNombramiento)
                            <span class="kt-badge kt-badge-warning kt-badge-sm ms-1">Obligatorio (Modo Estricto)</span>
                        @else
                            <span class="kt-badge kt-badge-secondary kt-badge-sm ms-1">Opcional</span>
                        @endif
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="kt-form-label mb-1">Número / Folio {{ $requiereNombramiento ? '*' : '' }}</label>
                            <input type="text" name="documento_numero" class="kt-input w-full" placeholder="Ej. OF-ROT-2026-01" @required($requiereNombramiento)>
                        </div>
                        <div>
                            <label class="kt-form-label mb-1">Fecha del documento</label>
                            <input type="date" name="documento_fecha" value="{{ now()->toDateString() }}" class="kt-input w-full">
                        </div>
                    </div>
                    <div>
                        <label class="kt-form-label mb-1">Archivo PDF {{ $requiereNombramiento ? '*' : '(opcional)' }}</label>
                        <input type="file" name="documento_pdf" accept="application/pdf" class="kt-input w-full" @required($requiereNombramiento)>
                    </div>
                </div>

                @if($requierePassword)
                <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                    <label class="kt-form-label mb-1" style="color: #713f12;">Contraseña actual *</label>
                    <input type="password" name="password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password" required>
                </div>
                @endif
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-primary">Ejecutar intercambio</button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL: CAMBIAR MODO DE GOBIERNO DE ASIGNACIONES --}}
@can('system.config')
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_modo_asignaciones">
    <div class="kt-modal-content max-w-[600px] w-full">
        <form method="POST" action="{{ route('admin.organigrama.areas.modo-asignaciones.update') }}">
            @csrf
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Modo de gobierno de asignaciones</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <div>
                    <label class="kt-form-label mb-1">Selecciona el modo de operación *</label>
                    <select id="modo_asignaciones_select" name="asignaciones_en_vivo_select" class="kt-select w-full" data-kt-select="true" required>
                        <option value="0" @selected(! $asignacionesEnVivo)>Modo Estricto — Exige Nombramiento PDF en cada cambio de personal y Acta para estructura</option>
                        <option value="1" @selected($asignacionesEnVivo)>Modo Flexible — Acta solo para estructura; cambios de personal en vivo en el diagrama</option>
                    </select>
                    <input type="hidden" id="modo_asignaciones_value" name="asignaciones_en_vivo" value="{{ $asignacionesEnVivo ? '1' : '0' }}">
                </div>
                @if($requierePassword)
                <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                    <label class="kt-form-label mb-1" style="color: #713f12;">Contraseña actual *</label>
                    <input type="password" name="password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password" required>
                </div>
                @endif
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-primary">Guardar modo</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- MODAL: CONFIRMACIÓN DE BAJA LÓGICA --}}
<div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_delete_confirm">
    <div class="kt-modal-content max-w-[460px] w-full">
        <form id="form_delete_generic" method="POST" action="">
            @csrf
            @method('DELETE')
            <div class="kt-modal-header">
                <h3 class="kt-modal-title">Confirmar baja lógica</h3>
                <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                    <i class="ki-filled ki-cross"></i>
                </button>
            </div>
            <div class="kt-modal-body flex flex-col gap-4">
                <p class="text-sm text-secondary-foreground" id="delete_confirm_message">¿Concluir esta adscripción? Se conservará en el historial.</p>
                @if($requierePassword)
                <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                    <label class="kt-form-label mb-1" style="color: #713f12;">Contraseña actual *</label>
                    <input type="password" name="password" id="delete_password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password" required>
                </div>
                @endif
            </div>
            <div class="kt-modal-footer justify-end gap-2">
                <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-destructive">Concluir</button>
            </div>
        </form>
    </div>
</div>
@endif

<div id="org-areas-config"
     data-read-only="{{ !empty($ssoOrganigramaSync) ? '1' : '0' }}"
     data-asig-api="{{ route('admin.organigrama.areas.asignaciones.data') }}"
     data-asig-store="{{ route('admin.organigrama.areas.asignaciones.store') }}"
     data-asig-update="{{ route('admin.organigrama.areas.asignaciones.update', 0) }}"
     data-asig-destroy="{{ route('admin.organigrama.areas.asignaciones.destroy', 0) }}"
     data-today="{{ now()->toDateString() }}"
     data-titulares-map='@json($titularesActivosPorUsuario)'
></div>

@push('scripts')
    @vite('resources/js/admin/organigrama-areas.js')
@endpush
@endsection
