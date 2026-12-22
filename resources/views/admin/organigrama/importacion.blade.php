@extends('layouts.backend.base')

@push('styles')
<style>
    .mermaid-dropzone {
        border: 2px dashed var(--border, #cbd5e1);
        border-radius: 0.75rem;
        transition: border-color 0.2s ease, background-color 0.2s ease;
        cursor: pointer;
    }
    .mermaid-dropzone.drag-over {
        border-color: #2563eb;
        background-color: rgba(37, 99, 235, 0.06);
    }
    .channel-stats-bg {
        background-image: url('{{ asset('assets/media/images/2600x1600/bg-3.png') }}');
    }
    .dark .channel-stats-bg {
        background-image: url('{{ asset('assets/media/images/2600x1600/bg-3-dark.png') }}');
    }
    #preview_summary_grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 0.625rem;
    }
    @media (max-width: 767px) {
        #preview_summary_grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    #import_preloader_overlay {
        position: fixed;
        inset: 0;
        z-index: 10050;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(3px);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }
    #import_preloader_overlay.hidden {
        display: none;
    }
    #import_preloader_overlay .import-preloader-dialog {
        width: 100%;
        max-width: 600px;
    }
    @keyframes orgSpin {
        to { transform: rotate(360deg); }
    }
    .org-spinner {
        width: 28px;
        height: 28px;
        border: 3px solid #dbeafe;
        border-top-color: #2563eb;
        border-radius: 9999px;
        animation: orgSpin 0.8s linear infinite;
        flex-shrink: 0;
    }
</style>
@endpush

@section('content')
<div class="kt-container-fixed">
    <div class="flex flex-wrap items-center justify-between gap-4 pb-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold leading-none text-mono">
                Importación de Estructura (Mermaid)
            </h1>
            <p class="text-sm text-secondary-foreground">
                Carga dependencias, áreas, puestos, usuarios (con rol) y asignaciones desde un archivo Mermaid estándar, con prueba previa antes de aplicar en borrador.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.organigrama.importacion.demo') }}" class="kt-btn kt-btn-primary kt-btn-sm">
                <i class="ki-filled ki-document"></i>
                Descargar archivo demo
            </a>
            <a href="{{ route('admin.organigrama.importacion.plantilla') }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-file-down"></i>
                Descargar plantilla .mmd
            </a>
            <a href="{{ route('admin.organigrama.importacion.plantilla_excel') }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-file-down"></i>
                Descargar plantilla excel
            </a>
            <a href="{{ route('admin.organigrama.index') }}" class="kt-btn kt-btn-outline kt-btn-sm">
                <i class="ki-filled ki-abstract-26"></i>
                Ver diagrama
            </a>
        </div>
    </div>

    @include('admin.organigrama.partials.sso-readonly-banner', ['ssoOrganigramaSync' => $ssoOrganigramaSync ?? false, 'versionVigente' => $versionVigente ?? null])

    @if(empty($ssoOrganigramaSync) && $requierePassword)
    <div class="mb-5 rounded-lg px-4 py-3 text-sm flex items-center gap-3" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
        <i class="ki-filled ki-lock-2 text-lg" style="color: #a16207;"></i>
        <div>
            <strong>Gobierno activo:</strong> Existe la versión definitiva <strong>v{{ $versionVigente?->numero_version }}</strong>. La prueba de validación no modifica la base de datos; al autorizar la aplicación se exigirá tu contraseña y los cambios se guardarán estrictamente en un <strong>borrador</strong>.
        </div>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {{-- COLUMNA IZQUIERDA (7 cols): CARGA DRAG & DROP + PRUEBA + AUTORIZACIÓN --}}
        <div class="lg:col-span-7 flex flex-col gap-6">
            @if(!empty($ssoOrganigramaSync))
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-base">Importación deshabilitada (Modo Solo Lectura SSO)</h3>
                </div>
                <div class="kt-card-content flex flex-col gap-3 text-sm text-secondary-foreground">
                    <p>
                        Esta aplicación recibe su estructura organizacional sincronizada automáticamente desde el <strong>SSO Central</strong>.
                        Para importar o modificar el organigrama mediante archivos Mermaid, realiza la operación en el servidor SSO Central.
                    </p>
                    <div>
                        <a href="{{ route('admin.organigrama.index') }}" class="kt-btn kt-btn-primary kt-btn-sm">
                            <i class="ki-filled ki-abstract-26"></i>
                            Volver al diagrama vigente
                        </a>
                    </div>
                </div>
            </div>
            @else
            {{-- Paso 1: Subir o pegar archivo Mermaid --}}
            <div class="kt-card">
                <div class="kt-card-header flex-wrap gap-2">
                    <h3 class="kt-card-title text-base">1. Cargar archivo Mermaid (.mmd / .txt)</h3>
                    <button type="button" id="btn_cargar_ejemplo" class="kt-btn kt-btn-outline kt-btn-sm">
                        <i class="ki-filled ki-code"></i>
                        Cargar ejemplo
                    </button>
                </div>
                <div class="kt-card-content flex flex-col gap-4">
                    <div id="mermaid_dropzone" class="mermaid-dropzone p-6 text-center flex flex-col items-center justify-center gap-2 bg-muted/20">
                        <i class="ki-filled ki-cloud-add text-3xl text-primary"></i>
                        <div class="text-sm font-semibold text-mono">
                            Arrastra y suelta tu archivo <code>.mmd</code> o <code>.txt</code> aquí
                        </div>
                        <div class="text-xs text-secondary-foreground">
                            o haz clic para seleccionarlo desde tu equipo (máx. 2 MB)
                        </div>
                        <span id="dropzone_filename" class="kt-badge kt-badge-primary kt-badge-outline hidden mt-1"></span>
                        <input type="file" id="mermaid_file_input" accept=".mmd,.txt,text/plain" class="hidden">
                    </div>

                    <div>
                        <label class="kt-form-label mb-1">Contenido Mermaid (puedes pegarlo o editarlo directamente)</label>
                        <textarea id="mermaid_content" rows="12" class="kt-input w-full font-mono text-xs leading-relaxed p-3" placeholder="flowchart TD&#10;    subgraph DEP_01[&quot;DEP-01 | DC | Dependencia Central&quot;]&#10;        DG[&quot;DG-01 | DG | Dirección General | N1 | TU_DIRECCION_GENERAL&quot;]&#10;    end"></textarea>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <button type="button" id="btn_limpiar_mermaid" class="kt-btn kt-btn-outline kt-btn-sm">
                            Limpiar
                        </button>
                        <button type="button" id="btn_validar_mermaid" class="kt-btn kt-btn-primary">
                            <i class="ki-filled ki-check-circle"></i>
                            Ejecutar prueba y validar (sin guardar)
                        </button>
                    </div>
                </div>
            </div>

            {{-- Paso 2: Resultado de la prueba y autorización --}}
            <div id="preview_card" class="kt-card hidden">
                <div class="kt-card-header flex-wrap gap-2">
                    <h3 class="kt-card-title text-base">2. Resultado de la prueba (Dry-Run)</h3>
                    <span id="preview_status_badge" class="kt-badge kt-badge-sm"></span>
                </div>
                <div class="kt-card-content flex flex-col gap-5">
                    {{-- Resumen numérico: 6 mini KPI cards estilo Dashboard en una sola línea --}}
                    <div id="preview_summary_grid" class="items-stretch"></div>

                    {{-- Errores --}}
                    <div id="preview_errors_box" class="hidden rounded-lg p-4 text-sm" style="background-color: #fee2e2; border: 1px solid #fca5a5; color: #991b1b;">
                        <div class="font-semibold mb-2 flex items-center gap-2">
                            <i class="ki-filled ki-cross-circle"></i>
                            Errores detectados (corrígelos antes de importar)
                        </div>
                        <ul id="preview_errors_list" class="list-disc ps-5 space-y-1 text-xs"></ul>
                    </div>

                    {{-- Advertencias --}}
                    <div id="preview_warnings_box" class="hidden rounded-lg p-4 text-sm" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                        <div class="font-semibold mb-2 flex items-center gap-2">
                            <i class="ki-filled ki-information-2"></i>
                            Observaciones / registros existentes
                        </div>
                        <ul id="preview_warnings_list" class="list-disc ps-5 space-y-1 text-xs"></ul>
                    </div>

                    {{-- Tablas de previsualización --}}
                    <div id="preview_tables_wrapper" class="flex flex-col gap-4"></div>

                    {{-- Bloque de autorización y aplicación --}}
                    <div id="authorize_box" class="hidden border-t border-border pt-4 flex flex-col gap-4">
                        <div class="rounded-lg p-3 text-xs" style="background-color: #f1f5f9; border: 1px solid #cbd5e1; color: #334155;">
                            La prueba fue exitosa y la base de datos aún no ha sido modificada. Al autorizar, los datos se aplicarán en una transacción sobre el <strong>borrador activo</strong> del organigrama.
                        </div>

                        <div id="apply_password_wrapper" class="rounded-lg p-3 {{ $requierePassword ? '' : 'hidden' }}" style="background-color: #fef9c3; border: 1px solid #fde047; color: #713f12;">
                            <label class="kt-form-label mb-1" style="color: #713f12;">
                                Contraseña actual (obligatoria tras existir versión definitiva) *
                            </label>
                            <input type="password" id="apply_password" class="kt-input w-full" placeholder="Confirma tu contraseña" autocomplete="current-password">
                        </div>

                        <div class="flex justify-end">
                            <button type="button" id="btn_autorizar_aplicar" class="kt-btn kt-btn-success">
                                <i class="ki-filled ki-shield-tick"></i>
                                Autorizar y aplicar en borrador
                            </button>
                        </div>
                    </div>

                    {{-- Resultado final tras aplicar --}}
                    <div id="apply_result_box" class="hidden rounded-lg p-4 text-sm flex flex-col gap-3" style="background-color: #dcfce7; border: 1px solid #86efac; color: #166534;">
                        <div class="font-semibold flex items-center gap-2" id="apply_result_title"></div>
                        <div id="apply_result_details" class="text-xs"></div>
                        <div>
                            <a id="apply_result_link" href="#" class="kt-btn kt-btn-primary kt-btn-sm">
                                <i class="ki-filled ki-abstract-26"></i>
                                Abrir borrador en el diagrama
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            @endif
        </div>

        {{-- COLUMNA DERECHA (5 cols): INSTRUCCIONES DEL ESTÁNDAR + PROMPT PARA IA --}}
        <div class="lg:col-span-5 flex flex-col gap-6">
            {{-- Guía del estándar Mermaid --}}
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-base">Estándar Mermaid del Sistema</h3>
                </div>
                <div class="kt-card-content flex flex-col gap-4 text-xs text-secondary-foreground">
                    <p>
                        El archivo debe iniciar con <code class="bg-muted px-1.5 py-0.5 rounded">flowchart TD</code> y seguir estas directivas:
                    </p>

                    <div class="space-y-2.5">
                        <div>
                            <div class="font-semibold text-mono mb-0.5">1. Dependencias (<code>subgraph</code>)</div>
                            <code class="block bg-muted p-2 rounded font-mono text-[11px] overflow-x-auto">subgraph DEP_ID["CODIGO | SIGLAS | Nombre"] ... end</code>
                        </div>
                        <div>
                            <div class="font-semibold text-mono mb-0.5">2. Áreas / Unidades (nodos dentro del <code>subgraph</code>)</div>
                            <code class="block bg-muted p-2 rounded font-mono text-[11px] overflow-x-auto">ID["CODIGO | SIGLAS | Nombre | N1 | CLAVE_TIPO_UNIDAD"]</code>
                        </div>
                        <div>
                            <div class="font-semibold text-mono mb-0.5">3. Relaciones jerárquicas (soporta saltos de nivel)</div>
                            <code class="block bg-muted p-2 rounded font-mono text-[11px]">PADRE --&gt; HIJO &nbsp;&nbsp;(línea normal)<br>PADRE -.-&gt; STAFF &nbsp;(asesoría / staff)</code>
                        </div>
                        <div>
                            <div class="font-semibold text-mono mb-0.5">4. Puestos y Cargos (directiva <code>%% PUESTO:</code>)</div>
                            <code class="block bg-muted p-2 rounded font-mono text-[11px] overflow-x-auto">%% PUESTO: CODIGO | Nombre | N1 | Descripción</code>
                        </div>
                        <div>
                            <div class="font-semibold text-mono mb-0.5">5. Roles y Usuarios del sistema (si el rol no existe, se crea automáticamente)</div>
                            <code class="block bg-muted p-2 rounded font-mono text-[11px] overflow-x-auto">%% ROL: Nombre del Rol | Descripción (opcional)<br>%% USUARIO: username | Nombres | Ap. Paterno | Ap. Materno | correo | Rol</code>
                        </div>
                        <div>
                            <div class="font-semibold text-mono mb-0.5">6. Asignaciones (directiva <code>%% ASIGNACION:</code>)</div>
                            <code class="block bg-muted p-2 rounded font-mono text-[11px] overflow-x-auto">%% ASIGNACION: CODIGO_AREA | correo | CODIGO_PUESTO | titular | 2026-01-01</code>
                        </div>
                    </div>

                    <div class="border-t border-border pt-3">
                        <div class="font-semibold text-mono mb-1.5">Claves válidas de TIPO_UNIDAD:</div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($tiposUnidad as $tu)
                                <span class="kt-badge kt-badge-outline {{ $tu->valor === 'staff' ? 'kt-badge-warning' : 'kt-badge-primary' }} kt-badge-sm" title="{{ $tu->etiqueta }}">
                                    {{ $tu->catalogo }}
                                </span>
                            @endforeach
                        </div>
                    </div>

                    <div class="border-t border-border pt-3">
                        <div class="font-semibold text-mono mb-1.5">Roles del sistema disponibles:</div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($roles as $rol)
                                <span class="kt-badge kt-badge-outline kt-badge-secondary kt-badge-sm">{{ $rol->name }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- Prompt listo para copiar y pegar en cualquier IA --}}
            <div class="kt-card">
                <div class="kt-card-header flex-wrap gap-2">
                    <h3 class="kt-card-title text-base">Prompt para generar con IA</h3>
                    <button type="button" id="btn_copiar_prompt" class="kt-btn kt-btn-primary kt-btn-sm">
                        <i class="ki-filled ki-copy"></i>
                        Copiar prompt
                    </button>
                </div>
                <div class="kt-card-content flex flex-col gap-2">
                    <p class="text-xs text-secondary-foreground">
                        Copia este prompt, pégalo en tu asistente de IA junto con los datos de tu organización y sube el archivo Mermaid resultante en la zona de carga.
                    </p>
                    <textarea id="ai_prompt_text" readonly class="kt-input w-full font-mono text-[11px] leading-relaxed p-3" style="height: 600px; min-height: 600px; background-color: #f8fafc; color: #1e293b;">{{ $promptIa }}</textarea>
                </div>
            </div>
        </div>
    </div>
</div>

<textarea id="plantilla_ejemplo_hidden" class="hidden">{{ $plantillaEjemplo }}</textarea>

{{-- PRELOADER BLOQUEANTE CON PASOS EN VIVO --}}
<div id="import_preloader_overlay" class="hidden" role="dialog" aria-modal="true" aria-labelledby="preloader_title">
    <div class="kt-card import-preloader-dialog max-w-[600px] shadow-xl" style="width: 100%; max-width: 600px;">
        <div class="kt-card-content p-6 flex flex-col gap-4">
            <div class="flex items-center gap-3">
                <div class="org-spinner"></div>
                <div>
                    <h3 id="preloader_title" class="text-base font-semibold text-mono">Procesando importación...</h3>
                    <p id="preloader_subtitle" class="text-xs text-secondary-foreground">Por favor no cierres ni recargues esta ventana.</p>
                </div>
            </div>

            <div class="w-full h-2 rounded-full overflow-hidden" style="background-color: #e2e8f0;">
                <div id="preloader_bar" class="h-full transition-all duration-300" style="width: 15%; background-color: #2563eb;"></div>
            </div>

            <ul id="preloader_steps" class="flex flex-col gap-2 text-xs"></ul>
        </div>
    </div>
</div>

<div id="org-import-config"
     data-read-only="{{ !empty($ssoOrganigramaSync) ? '1' : '0' }}"
     data-validar-url="{{ route('admin.organigrama.importacion.validar') }}"
     data-aplicar-url="{{ route('admin.organigrama.importacion.aplicar') }}"
     data-csrf="{{ csrf_token() }}"
     data-requiere-password="{{ $requierePassword ? '1' : '0' }}"
></div>

@push('scripts')
    @vite('resources/js/admin/organigrama-importacion.js')
@endpush
@endsection
