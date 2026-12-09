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
                Mi Organigrama
            </h1>
            <p class="text-sm text-secondary-foreground">
                Vista ilustrativa de solo lectura: alterna entre tu estructura dependiente y el organigrama oficial completo.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @if($versionVigente)
                <span class="kt-badge kt-badge-success kt-badge-outline">
                    v{{ $versionVigente->numero_version }} · Oficial vigente (Solo lectura)
                </span>
                <span id="org_scope_count_badge"
                      class="kt-badge kt-badge-primary kt-badge-outline"
                      data-mi-count="{{ $totalAreasVisibles }}"
                      data-total-count="{{ $totalAreasOrganigrama }}">
                    {{ $totalAreasVisibles }} {{ $totalAreasVisibles === 1 ? 'unidad visible' : 'unidades visibles' }}
                </span>
            @else
                <span class="kt-badge kt-badge-secondary kt-badge-outline">
                    Sin versión oficial vigente
                </span>
            @endif
        </div>
    </div>

    @if($areasAsignadas->isNotEmpty())
        <div class="mb-5 rounded-lg px-4 py-3 text-sm flex flex-wrap items-center gap-2" style="background-color: #e0f2fe; border: 1px solid #7dd3fc; color: #0c4a6e;">
            <i class="ki-filled ki-user-tick text-base"></i>
            <span><strong>Tu adscripción vigente:</strong></span>
            @foreach($areasAsignadas as $asig)
                <span class="kt-badge kt-badge-sm" style="background-color: #ffffff; color: #0c4a6e; border: 1px solid #7dd3fc;">
                    {{ $asig['area_nombre'] }} · {{ $asig['puesto_nombre'] }} ({{ $asig['es_titular'] ? 'Titular' : 'Adscrito' }})
                </span>
            @endforeach
        </div>
    @endif

    <div id="organigrama_stage" class="kt-card">
        <div class="kt-card-header flex-wrap gap-3 py-4">
            <div class="flex flex-wrap items-center gap-2.5">
                {{-- Switch: Mi estructura vs Organigrama completo --}}
                <div id="org_scope_switch" class="inline-flex items-center rounded-lg border border-border bg-muted/40 p-0.5" role="group" aria-label="Alcance de visualización">
                    <button type="button"
                            data-org-scope="mi_estructura"
                            class="kt-btn kt-btn-sm kt-btn-primary rounded-md px-3"
                            title="Ver únicamente mi área y estructura dependiente">
                        <i class="ki-filled ki-user-tick"></i>
                        Mi estructura
                    </button>
                    <button type="button"
                            data-org-scope="completo"
                            class="kt-btn kt-btn-sm kt-btn-ghost rounded-md px-3"
                            title="Ver el organigrama oficial completo (solo lectura)">
                        <i class="ki-filled ki-abstract-26"></i>
                        Organigrama completo
                    </button>
                </div>

                <div class="min-w-[175px]">
                    <select id="org_layout_select" class="kt-select" data-kt-select="true">
                        <option value="top" selected>Arriba → Abajo</option>
                        <option value="left">Izquierda → Derecha</option>
                        <option value="bottom">Abajo → Arriba</option>
                        <option value="right">Derecha → Izquierda</option>
                    </select>
                </div>

                <label class="kt-input" style="width: 220px;">
                    <i class="ki-filled ki-magnifier"></i>
                    <input id="org_search_input" type="text" placeholder="Buscar en mi estructura..." autocomplete="off"/>
                </label>
            </div>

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
                <button type="button" id="btn_org_export_md" class="kt-btn kt-btn-outline kt-btn-sm" title="Exportar mi estructura a Markdown / Mermaid">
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
                    <h3 class="text-base font-semibold text-mono">Sin estructura asignada</h3>
                    <p class="text-sm text-secondary-foreground max-w-md">
                        Aún no cuentas con un área asignada en la versión oficial vigente del organigrama. Puedes cambiar a <strong>Organigrama completo</strong> para consultar la estructura pública.
                    </p>
                    @if($versionVigente && $totalAreasOrganigrama > 0)
                        <button type="button" id="btn_org_empty_ver_completo" class="kt-btn kt-btn-primary kt-btn-sm">
                            <i class="ki-filled ki-abstract-26"></i>
                            Ver organigrama completo
                        </button>
                    @endif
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
                        Unidad Staff / Asesoría
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-0.5 bg-slate-400"></span>
                        <span id="org_scope_footer_label">Solo lectura · Encapsulado a tu alcance jerárquico</span>
                    </span>
                </div>
                <div id="org_dep_legend" class="flex flex-wrap items-center gap-2"></div>
            </div>
        </div>

        {{-- MODAL: Ayuda visual --}}
        <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_organigrama_ayuda">
            <div class="kt-modal-content max-w-[600px] w-full">
                <div class="kt-modal-header">
                    <h3 class="kt-modal-title flex items-center gap-2">
                        <i class="ki-filled ki-question-2 text-primary"></i>
                        Guía visual de Mi Organigrama
                    </h3>
                    <button type="button" class="kt-modal-close" data-kt-modal-dismiss="true">
                        <i class="ki-filled ki-cross"></i>
                    </button>
                </div>
                <div class="kt-modal-body flex flex-col gap-4 text-xs text-secondary-foreground max-h-[70vh] overflow-y-auto">
                    <div>
                        <h4 class="text-sm font-semibold text-mono mb-2">Colores por nivel jerárquico</h4>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div class="flex items-center gap-2 rounded border border-border p-2"><span class="w-4 h-4 rounded-sm shrink-0" style="background:#2563eb;"></span><span><strong>Nivel 1</strong></span></div>
                            <div class="flex items-center gap-2 rounded border border-border p-2"><span class="w-4 h-4 rounded-sm shrink-0" style="background:#0284c7;"></span><span><strong>Nivel 2</strong></span></div>
                            <div class="flex items-center gap-2 rounded border border-border p-2"><span class="w-4 h-4 rounded-sm shrink-0" style="background:#0d9488;"></span><span><strong>Nivel 3</strong></span></div>
                            <div class="flex items-center gap-2 rounded border border-border p-2"><span class="w-4 h-4 rounded-sm shrink-0" style="background:#4f46e5;"></span><span><strong>Nivel 4</strong></span></div>
                            <div class="flex items-center gap-2 rounded border border-border p-2"><span class="w-4 h-4 rounded-sm shrink-0" style="background:#7c3aed;"></span><span><strong>Nivel 5</strong></span></div>
                            <div class="flex items-center gap-2 rounded border border-border p-2"><span class="w-4 h-4 rounded-sm shrink-0" style="background:#059669;"></span><span><strong>Nivel 6+</strong></span></div>
                        </div>
                    </div>
                    <div class="border-t border-border pt-3 space-y-2">
                        <h4 class="text-sm font-semibold text-mono">Líneas y bordes</h4>
                        <div class="flex items-center gap-3"><span class="w-12 h-0.5 shrink-0" style="background:#94a3b8;"></span><span><strong>Línea sólida:</strong> Dependencia jerárquica normal.</span></div>
                        <div class="flex items-center gap-3"><span class="w-12 shrink-0" style="border-top:2px dashed #d97706;"></span><span><strong>Línea punteada ámbar:</strong> Unidad Staff / Asesoría.</span></div>
                        <div class="flex items-center gap-3"><span class="w-12 flex justify-center shrink-0"><span class="h-6" style="border-left:2px solid #94a3b8;"></span></span><span><strong>Conector vertical continuo:</strong> Salto de nivel jerárquico.</span></div>
                    </div>
                </div>
                <div class="kt-modal-footer justify-end">
                    <button type="button" class="kt-btn kt-btn-primary kt-btn-sm" data-kt-modal-dismiss="true">Entendido</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="organigrama-config"
     data-tree-url="{{ route('admin.organigrama.mi_tree') }}"
     data-export-md-url="{{ route('admin.organigrama.mi_export_md') }}"
     data-csrf="{{ csrf_token() }}"
     data-can-edit="0"
     data-can-emit="0"
     data-requiere-password="0"
     data-version-id="{{ $versionVigente?->id ?? '' }}"
></div>

@push('scripts')
    @vite('resources/js/admin/organigrama.js')
@endpush
@endsection
