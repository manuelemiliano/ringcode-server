@extends('layouts.backend.base')

@push('styles')
<style>
    #organigrama_stage {
        position: relative;
        display: flex;
        flex-direction: column;
        background: var(--background, #ffffff);
    }
    #organigrama_stage.org-fullscreen-active,
    #organigrama_stage:fullscreen {
        width: 100vw;
        height: 100vh;
        padding: 0.75rem 1rem;
        overflow: hidden;
        box-sizing: border-box;
        z-index: 9999;
    }
    #organigrama_stage.org-fullscreen-active > .kt-card-content,
    #organigrama_stage:fullscreen > .kt-card-content {
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
        min-height: 0;
        padding: 0.75rem 0 0 0;
    }
    #organigrama_stage.org-fullscreen-active #organigrama_chart_wrapper,
    #organigrama_stage:fullscreen #organigrama_chart_wrapper {
        flex: 1 1 auto;
        width: 100%;
        height: 100% !important;
        min-height: 0;
    }
    #organigrama_chart_wrapper {
        position: relative;
        width: 100%;
        height: 68vh;
        min-height: 520px;
        border-radius: 0.75rem;
        overflow: hidden;
    }
    #organigrama_chart {
        width: 100%;
        height: 100%;
    }
    #organigrama_chart svg.svg-chart-container {
        width: 100%;
        height: 100%;
        display: block;
    }
</style>
@endpush

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center justify-between gap-4 pb-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold leading-none text-mono">
                Estructura
            </h1>
            <p class="text-sm text-secondary-foreground">
                Fuente única de verdad jerárquica, versionada y auditable de la estructura organizacional.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <span id="org_version_badge" class="kt-badge kt-badge-outline kt-badge-primary">
                Cargando versión...
            </span>

            <a id="org_acta_link" href="#" target="_blank" class="kt-btn kt-btn-outline kt-btn-sm hidden">
                <i class="ki-filled ki-file-down"></i>
                Descargar Acta (PDF)
            </a>

            @can('organigrama.areas.manage')
            <a href="{{ route('admin.organigrama.areas.index') }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-office-bag"></i>
                Áreas y asignaciones
            </a>
            @endcan

            @if(empty($ssoOrganigramaSync))
            @can('organigrama.edit')
            <button type="button" id="btn_org_cargar_borrador" class="kt-btn kt-btn-warning kt-btn-sm hidden">
                <i class="ki-filled ki-notepad-edit"></i>
                <span id="btn_org_cargar_borrador_label">Cargar borrador</span>
            </button>
            <button type="button" id="btn_org_nuevo_nodo" class="kt-btn kt-btn-primary kt-btn-sm">
                <i class="ki-filled ki-plus-circle"></i>
                Nueva unidad
            </button>
            @endcan

            @can('organigrama.emit')
            <button type="button" id="btn_org_emitir" class="kt-btn kt-btn-success kt-btn-sm hidden">
                <i class="ki-filled ki-shield-tick"></i>
                Emitir versión definitiva
            </button>
            @endcan
            @endif
        </div>
    </div>

    @include('admin.organigrama.partials.sso-readonly-banner', ['ssoOrganigramaSync' => $ssoOrganigramaSync ?? false, 'versionVigente' => $versionVigente ?? null])

    @if(empty($ssoOrganigramaSync) && $requierePassword)
    <div class="mb-5 rounded-lg px-4 py-3 text-sm flex items-center gap-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
        <i class="ki-filled ki-lock-2 text-lg" style="color: #a16207;"></i>
        <div>
            <strong>Gobierno activo:</strong> Ya existe una versión definitiva en el sistema. Toda modificación posterior exige verificar tu contraseña, se aplica sobre una versión <strong>borrador</strong> sin alterar la versión oficial vigente y queda registrada en auditoría.
        </div>
    </div>
    @endif

    {{-- Escenario principal (incluye barra de controles, lienzo y modales para operar en pantalla completa) --}}
    <div id="organigrama_stage" class="kt-card">
        <div class="kt-card-header flex-wrap gap-3 py-4">
            <div class="flex flex-wrap items-center gap-2.5">
                {{-- Switch: Mi estructura vs Organigrama general --}}
                <div id="org_scope_switch" class="inline-flex items-center rounded-lg border border-border bg-muted/40 p-0.5" role="group" aria-label="Alcance de visualización">
                    <button type="button"
                            data-org-scope="mi_estructura"
                            class="kt-btn kt-btn-sm {{ $defaultScope === 'mi_estructura' ? 'kt-btn-primary' : 'kt-btn-ghost' }} rounded-md px-3"
                            title="Ver únicamente mi área y estructura dependiente">
                        <i class="ki-filled ki-user-tick"></i>
                        Mi estructura
                    </button>
                    @if($canViewGeneral)
                        <button type="button"
                                data-org-scope="completo"
                                class="kt-btn kt-btn-sm {{ $defaultScope === 'completo' ? 'kt-btn-primary' : 'kt-btn-ghost' }} rounded-md px-3"
                                title="Ver el organigrama general completo">
                            <i class="ki-filled ki-abstract-26"></i>
                            Organigrama general
                        </button>
                    @endif
                </div>

                {{-- Selector de Versión --}}
                <div class="min-w-[230px]">
                    <select id="org_version_select" class="kt-select" data-kt-select="true" data-kt-select-placeholder="Seleccionar versión">
                        @foreach($versiones as $ver)
                            <option value="{{ $ver->id }}" @selected($versionActual && $versionActual->id === $ver->id)>
                                v{{ $ver->numero_version }} —
                                @if($ver->estado === 'definitiva') Definitiva vigente
                                @elseif($ver->estado === 'borrador') Borrador editable
                                @else Histórica ({{ $ver->acta_fecha?->format('Y-m-d') ?? 'Sin fecha' }})
                                @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Filtro por Dependencia --}}
                <div class="min-w-[210px]">
                    <select id="org_dependencia_select" class="kt-select" data-kt-select="true" data-kt-select-placeholder="Todas las dependencias">
                        <option value="">Todas las dependencias</option>
                        @foreach($dependencias as $dep)
                            <option value="{{ $dep->id }}">{{ $dep->siglas ? "{$dep->siglas} - " : '' }}{{ $dep->nombre }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Orientación por iconos --}}
                <div id="org_layout_group" class="inline-flex items-center rounded-lg border border-border bg-muted/40 p-0.5" role="group" aria-label="Orientación del organigrama">
                    <button type="button" data-org-layout="top" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-primary rounded-md" title="Arriba → Abajo" aria-label="Arriba a Abajo">
                        <i class="ki-filled ki-arrow-down"></i>
                    </button>
                    <button type="button" data-org-layout="left" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost rounded-md" title="Izquierda → Derecha" aria-label="Izquierda a Derecha">
                        <i class="ki-filled ki-arrow-right"></i>
                    </button>
                    <button type="button" data-org-layout="bottom" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost rounded-md" title="Abajo → Arriba" aria-label="Abajo a Arriba">
                        <i class="ki-filled ki-arrow-up"></i>
                    </button>
                    <button type="button" data-org-layout="right" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost rounded-md" title="Derecha → Izquierda" aria-label="Derecha a Izquierda">
                        <i class="ki-filled ki-arrow-left"></i>
                    </button>
                </div>

                {{-- Búsqueda en vivo --}}
                <label class="kt-input w-[220px]">
                    <i class="ki-filled ki-magnifier"></i>
                    <input id="org_search_input" type="text" placeholder="Buscar unidad o titular..." autocomplete="off"/>
                </label>
            </div>

            {{-- Controles de visualización y exportación --}}
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" id="btn_org_dep_frames" class="kt-btn kt-btn-primary kt-btn-sm" title="Mostrar u ocultar marcos pastel por dependencia">
                    <i class="ki-filled ki-category"></i>
                    Dependencias
                </button>
                <button type="button" id="btn_org_compact" class="kt-btn kt-btn-outline kt-btn-sm" title="Alternar modo compacto / extendido">
                    <i class="ki-filled ki-row-horizontal"></i>
                    Compacto
                </button>
                <button type="button" id="btn_org_zoom_in" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Acercar">
                    <i class="ki-filled ki-plus"></i>
                </button>
                <button type="button" id="btn_org_zoom_out" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Alejar">
                    <i class="ki-filled ki-minus"></i>
                </button>
                <button type="button" id="btn_org_fit" class="kt-btn kt-btn-outline kt-btn-sm" title="Ajustar vista">
                    <i class="ki-filled ki-focus"></i>
                    Ajustar
                </button>
                <button type="button" id="btn_org_expand" class="kt-btn kt-btn-outline kt-btn-sm" title="Expandir todo">
                    Expandir
                </button>
                <button type="button" id="btn_org_collapse" class="kt-btn kt-btn-outline kt-btn-sm" title="Colapsar todo">
                    Colapsar
                </button>
                <button type="button" id="btn_org_export_svg" class="kt-btn kt-btn-outline kt-btn-sm" title="Exportar a SVG">
                    <i class="ki-filled ki-code"></i>
                    SVG
                </button>
                <button type="button" id="btn_org_export_png" class="kt-btn kt-btn-outline kt-btn-sm" title="Exportar a PNG">
                    <i class="ki-filled ki-picture"></i>
                    PNG
                </button>
                <button type="button" id="btn_org_export_md" class="kt-btn kt-btn-outline kt-btn-sm" title="Exportar a Markdown / Mermaid (.md) para editar o reimportar">
                    <i class="ki-filled ki-document"></i>
                    MD
                </button>
                <button type="button" id="btn_org_ayuda" class="kt-btn kt-btn-outline kt-btn-icon kt-btn-sm" title="Ayuda: iconografía, colores y líneas" aria-label="Ayuda del organigrama">
                    <i class="ki-filled ki-question-2"></i>
                </button>
                <button type="button" id="btn_org_fullscreen" class="kt-btn kt-btn-primary kt-btn-sm" title="Pantalla completa">
                    <i class="ki-filled ki-maximize"></i>
                    Pantalla completa
                </button>
            </div>
        </div>

        <div class="kt-card-content p-4">
            <div id="organigrama_chart_wrapper" class="bg-muted/30 border border-border">
                <div id="organigrama_chart"></div>
                <div id="organigrama_empty" class="hidden absolute inset-0 flex flex-col items-center justify-center gap-3 text-center p-6">
                    <i class="ki-filled ki-abstract-26 text-4xl text-muted-foreground"></i>
                    <h3 class="text-base font-semibold text-mono">Aún no hay unidades en esta versión</h3>
                    <p class="text-sm text-secondary-foreground max-w-md">
                        Registra primero una dependencia en <a href="{{ route('admin.organigrama.dependencias.index') }}" class="underline font-semibold">Dependencias</a> y agrega la unidad raíz para comenzar a construir el organigrama.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 text-xs text-secondary-foreground">
                <div class="flex flex-wrap items-center gap-4">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm border border-primary bg-primary/15"></span>
                        Unidad de línea (Normal)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm border-2 border-dashed border-amber-500 bg-amber-500/15"></span>
                        Unidad Staff / Asesoría (conector discontinuo)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-0.5 bg-slate-400"></span>
                        <span id="org_scope_footer_label">Soporte automático de saltos de nivel jerárquico</span>
                    </span>
                </div>
                <div id="org_dep_legend" class="flex flex-wrap items-center gap-2"></div>
            </div>

            @if($areasAsignadas->isNotEmpty())
                <div id="org_mi_adscripcion_footer"
                     class="mt-3 rounded-lg px-4 py-3 text-sm flex flex-wrap items-center gap-2 {{ $defaultScope === 'mi_estructura' ? '' : 'hidden' }}"
                     style="background-color: #e0f2fe; border: 1px solid #7dd3fc; color: #0c4a6e;">
                    <i class="ki-filled ki-user-tick text-base"></i>
                    <span><strong>Tu adscripción vigente:</strong></span>
                    @foreach($areasAsignadas as $asig)
                        <span class="kt-badge kt-badge-sm" style="background-color: #ffffff; color: #0c4a6e; border: 1px solid #7dd3fc;">
                            {{ $asig['area_nombre'] }} · {{ $asig['puesto_nombre'] }} ({{ $asig['es_titular'] ? 'Titular' : 'Adscrito' }})
                        </span>
                    @endforeach
                </div>
            @endif
        </div>

        @if(empty($ssoOrganigramaSync))
        {{-- MODAL: Alta / Edición de Unidad directamente desde el organigrama --}}
        <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_organigrama_nodo">
            <div class="kt-modal-content max-w-[600px] w-full">
                <form id="form_organigrama_nodo">
                    <input type="hidden" name="area_id" id="node_area_id" value="">
                    <input type="hidden" name="version_id" id="node_version_id" value="">
                    <div class="kt-modal-header">
                        <h3 class="kt-modal-title" id="modal_nodo_title">Unidad organizacional</h3>
                        <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                            <i class="ki-filled ki-cross"></i>
                        </button>
                    </div>
                    <div class="kt-modal-body flex flex-col gap-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="kt-form-label mb-1">Código *</label>
                                <input type="text" name="codigo" id="node_codigo" class="kt-input w-full" placeholder="Ej. DIR-TI-01" required>
                            </div>
                            <div>
                                <label class="kt-form-label mb-1">Siglas</label>
                                <input type="text" name="siglas" id="node_siglas" class="kt-input w-full" placeholder="Ej. DTI">
                            </div>
                            <div>
                                <label class="kt-form-label mb-1">Nivel jerárquico *</label>
                                <select name="nivel_jerarquico" id="node_nivel_jerarquico" class="kt-select w-full"
                                        data-kt-select="true"
                                        data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'
                                        required>
                                    @for($lvl = 1; $lvl <= 10; $lvl++)
                                        <option value="{{ $lvl }}">Nivel {{ $lvl }}</option>
                                    @endfor
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="md:col-span-2">
                                <label class="kt-form-label mb-1">Nombre de la unidad *</label>
                                <input type="text" name="nombre" id="node_nombre" class="kt-input w-full" placeholder="Ej. Dirección de Tecnologías de la Información" required>
                            </div>
                            <div>
                                <label class="kt-form-label mb-1">Tipo de unidad *</label>
                                <select name="tipo_unidad_id" id="node_tipo_unidad_id" class="kt-select w-full"
                                        data-kt-select="true"
                                        data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'
                                        required>
                                    <option value="">Seleccionar...</option>
                                    @foreach($tiposUnidad as $tu)
                                        <option value="{{ $tu->id }}">{{ $tu->etiqueta }} ({{ $tu->valor === 'staff' ? 'Staff' : 'Normal' }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="kt-form-label mb-1">Dependencia *</label>
                                <select name="dependencia_id" id="node_dependencia_id" class="kt-select w-full"
                                        data-kt-select="true"
                                        data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar dependencia...", "optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'
                                        required>
                                    <option value="">Seleccionar dependencia...</option>
                                    @foreach($dependencias as $dep)
                                        <option value="{{ $dep->id }}">{{ $dep->siglas ? "{$dep->siglas} - " : '' }}{{ $dep->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="kt-form-label mb-1">Área padre (Jefe directo)</label>
                                <select name="area_padre_id" id="node_area_padre_id" class="kt-select w-full"
                                        data-kt-select="true"
                                        data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar área padre...", "optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'>
                                    <option value="">Sin padre (Unidad raíz)</option>
                                    @foreach($areasDisponibles as $ar)
                                        <option value="{{ $ar->id }}">N{{ $ar->nivel_jerarquico }} · {{ $ar->codigo }} - {{ $ar->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="border-t border-border pt-3">
                            <p class="text-xs font-semibold text-secondary-foreground mb-2">Titular de la unidad (opcional)</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="kt-form-label mb-1">Usuario titular</label>
                                    <select name="titular_usuario_id" id="node_titular_usuario_id" class="kt-select w-full"
                                            data-kt-select="true"
                                            data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar usuario...", "optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'>
                                        <option value="">Sin titular asignado</option>
                                        @foreach($usuarios as $usr)
                                            <option value="{{ $usr->id }}">{{ trim("{$usr->nombres} {$usr->apellido_paterno} {$usr->apellido_materno}") }} ({{ $usr->correo }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="kt-form-label mb-1">Puesto / Cargo</label>
                                    <select name="titular_puesto_cargo_id" id="node_titular_puesto_cargo_id" class="kt-select w-full"
                                            data-kt-select="true"
                                            data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar puesto...", "optionsClass": "kt-scrollable overflow-auto max-h-[220px]"}'>
                                        <option value="">Seleccionar puesto...</option>
                                        @foreach($puestos as $puesto)
                                            <option value="{{ $puesto->id }}">{{ $puesto->nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div id="node_password_wrapper" class="rounded-lg p-3 {{ $requierePassword ? '' : 'hidden' }}" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                            <label class="kt-form-label mb-1" style="color: #713f12;">
                                Contraseña actual (obligatoria tras existir versión definitiva) *
                            </label>
                            <input type="password" name="password" id="node_password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password">
                        </div>
                    </div>
                    <div class="kt-modal-footer justify-end gap-2">
                        <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                        <button type="submit" id="btn_node_submit" class="kt-btn kt-btn-primary">Guardar en borrador</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- MODAL: Cargar / crear borrador editable a partir de la versión seleccionada --}}
        <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_organigrama_borrador">
            <div class="kt-modal-content max-w-[600px] w-full">
                <form id="form_organigrama_borrador">
                    <input type="hidden" name="base_version_id" id="borrador_base_version_id" value="">
                    <div class="kt-modal-header">
                        <h3 class="kt-modal-title">Cargar borrador para edición</h3>
                        <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                            <i class="ki-filled ki-cross"></i>
                        </button>
                    </div>
                    <div class="kt-modal-body flex flex-col gap-4">
                        <p class="text-sm text-secondary-foreground">
                            Se creará y cargará un borrador editable tomando como base la versión seleccionada, sin modificar la versión definitiva vigente.
                        </p>
                        @if($requierePassword)
                        <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                            <label class="kt-form-label mb-1" style="color: #713f12;">Contraseña actual *</label>
                            <input type="password" name="password" id="borrador_password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password" required>
                        </div>
                        @endif
                    </div>
                    <div class="kt-modal-footer justify-end gap-2">
                        <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                        <button type="submit" class="kt-btn kt-btn-primary">Cargar borrador</button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        {{-- MODAL: Ayuda visual (iconografía, colores de recuadros y tipos de líneas) --}}
        <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_organigrama_ayuda">
            <div class="kt-modal-content max-w-[600px] w-full">
                <div class="kt-modal-header">
                    <h3 class="kt-modal-title flex items-center gap-2">
                        <i class="ki-filled ki-question-2 text-primary"></i>
                        Guía visual e iconografía del Organigrama
                    </h3>
                    <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                        <i class="ki-filled ki-cross"></i>
                    </button>
                </div>
                <div class="kt-modal-body flex flex-col gap-5 text-xs text-secondary-foreground max-h-[70vh] overflow-y-auto">
                    {{-- Colores por nivel jerárquico --}}
                    <div>
                        <h4 class="text-sm font-semibold text-mono mb-2">1. Color de los recuadros por nivel jerárquico</h4>
                        <p class="mb-2">La barra superior y la etiqueta <code>N1..N6</code> de cada tarjeta identifican el nivel jerárquico de la unidad:</p>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div class="flex items-center gap-2 rounded border border-border p-2">
                                <span class="w-4 h-4 rounded-sm shrink-0" style="background:#2563eb;"></span>
                                <span><strong>Nivel 1</strong> · Dirección General</span>
                            </div>
                            <div class="flex items-center gap-2 rounded border border-border p-2">
                                <span class="w-4 h-4 rounded-sm shrink-0" style="background:#0284c7;"></span>
                                <span><strong>Nivel 2</strong> · Direcciones</span>
                            </div>
                            <div class="flex items-center gap-2 rounded border border-border p-2">
                                <span class="w-4 h-4 rounded-sm shrink-0" style="background:#0d9488;"></span>
                                <span><strong>Nivel 3</strong> · Subdirecciones</span>
                            </div>
                            <div class="flex items-center gap-2 rounded border border-border p-2">
                                <span class="w-4 h-4 rounded-sm shrink-0" style="background:#4f46e5;"></span>
                                <span><strong>Nivel 4</strong> · Departamentos / Unidades</span>
                            </div>
                            <div class="flex items-center gap-2 rounded border border-border p-2">
                                <span class="w-4 h-4 rounded-sm shrink-0" style="background:#7c3aed;"></span>
                                <span><strong>Nivel 5</strong> · Coordinaciones</span>
                            </div>
                            <div class="flex items-center gap-2 rounded border border-border p-2">
                                <span class="w-4 h-4 rounded-sm shrink-0" style="background:#059669;"></span>
                                <span><strong>Nivel 6+</strong> · Operativo</span>
                            </div>
                        </div>
                    </div>

                    {{-- Tipos de líneas y bordes --}}
                    <div class="border-t border-border pt-4">
                        <h4 class="text-sm font-semibold text-mono mb-2">2. Tipos de líneas y bordes</h4>
                        <div class="space-y-2.5">
                            <div class="flex items-center gap-3">
                                <span class="w-12 h-0.5 shrink-0" style="background:#94a3b8;"></span>
                                <div><strong class="text-mono">Línea sólida gris + borde continuo:</strong> Dependencia jerárquica directa de línea (normal).</div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="w-12 shrink-0" style="border-top:2px dashed #d97706;"></span>
                                <div><strong class="text-mono">Línea punteada ámbar + borde discontinuo + etiqueta Staff:</strong> Unidad de tipo <em>Staff / Asesoría</em> (apoyo consultivo o jurídico, no mando operativo).</div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="w-12 flex justify-center shrink-0"><span class="h-6" style="border-left:2px solid #94a3b8;"></span></span>
                                <div><strong class="text-mono">Conector vertical continuo sin tarjeta intermedia:</strong> Salto de nivel jerárquico (por ejemplo, una unidad de Nivel 3 o 4 que reporta directo a Nivel 1 sin pasar por Nivel 2).</div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="w-12 h-1 shrink-0 rounded" style="background:#2563eb;"></span>
                                <div><strong class="text-mono">Línea resaltada más gruesa:</strong> Cadena de mando destacada al utilizar el buscador en vivo.</div>
                            </div>
                        </div>
                    </div>

                    {{-- Iconografía y controles --}}
                    <div class="border-t border-border pt-4">
                        <h4 class="text-sm font-semibold text-mono mb-2">3. Botones e iconografía</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div><strong class="text-mono">+ Sub / Editar:</strong> Crear subordinado o editar unidad y titular desde la tarjeta.</div>
                            <div><strong class="text-mono">+ N / − N (en tarjeta):</strong> Expandir o colapsar los N subordinados directos.</div>
                            <div><strong class="text-mono">Compacto:</strong> Alterna entre tarjetas resumidas y extendidas (con correo y código).</div>
                            <div><strong class="text-mono">SVG / PNG:</strong> Descarga el organigrama como gráfico vectorial o imagen.</div>
                            <div><strong class="text-mono">MD:</strong> Exporta el organigrama en Markdown/Mermaid para editarlo y reimportarlo.</div>
                            <div><strong class="text-mono">Pantalla completa:</strong> Expande el lienzo al 100% manteniendo controles y modales activos.</div>
                        </div>
                    </div>
                </div>
                <div class="kt-modal-footer justify-end">
                    <button type="button" class="kt-btn kt-btn-primary kt-btn-sm" data-kt-modal-dismiss="true">Entendido</button>
                </div>
            </div>
        </div>

        @if(empty($ssoOrganigramaSync))
        {{-- MODAL: Emitir versión definitiva (Acta PDF + Contraseña) --}}
        <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_organigrama_emitir">
            <div class="kt-modal-content max-w-[600px] w-full">
                <form id="form_organigrama_emitir" enctype="multipart/form-data">
                    <input type="hidden" name="version_id" id="emit_version_id" value="{{ $borradorActivo?->id }}">
                    <div class="kt-modal-header">
                        <h3 class="kt-modal-title">Emitir versión definitiva inmutable</h3>
                        <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                            <i class="ki-filled ki-cross"></i>
                        </button>
                    </div>
                    <div class="kt-modal-body flex flex-col gap-4">
                        <div class="rounded-lg bg-muted p-3 text-xs text-secondary-foreground">
                            Al oficializar este borrador, la versión quedará <strong>estrictamente inmutable</strong>, se generará el snapshot completo con hash <strong>SHA-256</strong> y cualquier versión definitiva previa pasará a estado <strong>histórica</strong>.
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="kt-form-label mb-1">Número de Acta *</label>
                                <input type="text" name="acta_numero" class="kt-input w-full" placeholder="Ej. ACTA-ORD-2026-01" required>
                            </div>
                            <div>
                                <label class="kt-form-label mb-1">Fecha de Acta *</label>
                                <input type="date" name="acta_fecha" class="kt-input w-full" value="{{ now()->toDateString() }}" required>
                            </div>
                        </div>

                        <div>
                            <label class="kt-form-label mb-1">Archivo del Acta (PDF obligatorio, máx. 20 MB) *</label>
                            <input type="file" name="acta_pdf" accept="application/pdf" class="kt-input w-full" required>
                        </div>

                        <div>
                            <label class="kt-form-label mb-1">Observaciones</label>
                            <textarea name="observaciones" rows="2" class="kt-input w-full" placeholder="Acuerdo o sesión que aprueba la estructura..."></textarea>
                        </div>

                        <div class="rounded-lg p-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                            <label class="kt-form-label mb-1" style="color: #713f12;">
                                Confirmar contraseña del usuario autenticado *
                            </label>
                            <input type="password" name="password" class="kt-input w-full" placeholder="Ingresa tu contraseña actual" autocomplete="current-password" required>
                        </div>
                    </div>
                    <div class="kt-modal-footer justify-end gap-2">
                        <button type="button" class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">Cancelar</button>
                        <button type="submit" class="kt-btn kt-btn-success">
                            <i class="ki-filled ki-shield-tick"></i>
                            Emitir versión definitiva
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif
    </div>

    {{-- Bitácora reciente de auditoría del organigrama --}}
    <div class="kt-card mt-6">
        <div class="kt-card-header">
            <h3 class="kt-card-title text-sm">Bitácora de auditoría reciente del Organigrama</h3>
        </div>
        <div class="kt-card-content p-0">
            <div class="kt-scrollable-x-auto">
                <table class="kt-table table-auto kt-table-border">
                    <thead>
                        <tr>
                            <th class="p-3">Fecha</th>
                            <th class="p-3">Acción</th>
                            <th class="p-3">Versión</th>
                            <th class="p-3">Usuario</th>
                            <th class="p-3">Contraseña</th>
                            <th class="p-3">Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($ultimasAuditorias as $aud)
                        <tr>
                            <td class="p-3 text-xs whitespace-nowrap">{{ $aud->created_at?->format('Y-m-d H:i:s') }}</td>
                            <td class="p-3 text-xs font-medium">{{ $aud->accion }}</td>
                            <td class="p-3 text-xs">{{ $aud->version ? 'v' . $aud->version->numero_version : '—' }}</td>
                            <td class="p-3 text-xs">{{ $aud->usuario ? trim("{$aud->usuario->nombres} {$aud->usuario->apellido_paterno}") : 'Sistema' }}</td>
                            <td class="p-3 text-xs">
                                @if($aud->password_verificado)
                                    <span class="kt-badge kt-badge-success kt-badge-sm">Verificada</span>
                                @else
                                    <span class="kt-badge kt-badge-secondary kt-badge-sm">N/A</span>
                                @endif
                            </td>
                            <td class="p-3 text-xs text-secondary-foreground">{{ $aud->observaciones ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="p-4 text-center text-sm text-secondary-foreground">Sin registros de auditoría aún.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="organigrama-config"
     data-tree-url="{{ route('admin.organigrama.tree') }}"
     data-export-md-url="{{ route('admin.organigrama.export.md') }}"
     data-mi-equipo-url="{{ url('/organigrama/mi-organigrama/equipo') }}"
     data-delegaciones-store-url="{{ route('admin.organigrama.delegaciones.store') }}"
     data-delegaciones-destroy-url="{{ url('/organigrama/mi-organigrama/delegaciones') }}"
     data-save-node-url="{{ route('admin.organigrama.nodos.save') }}"
     data-destroy-node-url="{{ route('admin.organigrama.nodos.destroy', 0) }}"
     data-emit-url="{{ route('admin.organigrama.emitir') }}"
     data-create-draft-url="{{ route('admin.organigrama.borrador.create') }}"
     data-csrf="{{ csrf_token() }}"
     data-default-scope="{{ $defaultScope }}"
     data-read-only="{{ !empty($ssoOrganigramaSync) ? '1' : '0' }}"
     data-can-edit="{{ empty($ssoOrganigramaSync) && auth()->user()?->can('organigrama.edit') ? '1' : '0' }}"
     data-asignaciones-en-vivo="{{ empty($ssoOrganigramaSync) && $asignacionesEnVivo ? '1' : '0' }}"
     data-can-emit="{{ empty($ssoOrganigramaSync) && auth()->user()?->can('organigrama.emit') ? '1' : '0' }}"
     data-requiere-password="{{ $requierePassword ? '1' : '0' }}"
     data-version-id="{{ $versionActual?->id }}"
     data-borrador-id="{{ $borradorActivo?->id ?? '' }}"
     data-borrador-version="{{ $borradorActivo?->numero_version ?? '' }}"
></div>

@push('scripts')
    @vite('resources/js/admin/organigrama.js')
@endpush
@endsection
