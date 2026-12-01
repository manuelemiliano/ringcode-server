@extends('layouts.backend.base')

@section('content')
    @php
        $currentScope = old('scope_type', $policy->scope_type instanceof \App\Enums\AuditPolicyScope ? $policy->scope_type->value : 'permission');
        $currentMode = old('capture_mode', $policy->capture_mode instanceof \App\Enums\AuditCaptureMode ? $policy->capture_mode->value : 'payload_filtered');
        $allowlistInit = old('allowlist', $policy->allowlist ?? []);
        $denylistInit = old('denylist', $policy->denylist ?? []);
        $maskedInit = old('masked_fields', $policy->masked_fields ?? []);
    @endphp

    <style>
        .policy-form-row {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            gap: 0.75rem 1.5rem;
        }
        .policy-form-label {
            width: 100%;
            max-width: 15rem;
            padding-top: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #252f4a;
            flex-shrink: 0;
        }
        .policy-form-control {
            flex: 1 1 20rem;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        .policy-mode-card {
            display: flex;
            align-items: flex-start;
            gap: 0.85rem;
            padding: 1rem 1.15rem;
            border-radius: 0.5rem;
            border: 1px solid #dbdfe9;
            background-color: #ffffff;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .policy-mode-card:hover {
            border-color: #1b84ff;
            background-color: #f8fbff;
        }
        .policy-chip-tray {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            min-height: 2.75rem;
            padding: 0.55rem 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid #dbdfe9;
            background-color: #fcfcfc;
        }
        .policy-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.65rem;
            border-radius: 9999px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.75rem;
            background-color: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }
        .policy-sandbox-pre {
            display: block;
            width: 100%;
            max-height: 20rem;
            padding: 1rem;
            margin: 0;
            border-radius: 0.5rem;
            border: 1px solid #dbdfe9;
            background-color: #f9fafb;
            color: #1e293b;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 12.5px;
            line-height: 1.55;
            overflow-y: auto;
            overflow-x: auto;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
            box-sizing: border-box;
        }
    </style>

    {{-- Encabezado --}}
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <h1 class="text-xl font-medium leading-none text-mono">{{ $pageTitle }}</h1>
                <span class="text-sm text-secondary-foreground">
                    Configura las reglas dinámicas de captura, filtrado y redacción PII sin modificar la tabla <code>permissions</code>
                </span>
            </div>
            <div class="flex items-center gap-2.5">
                <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-arrow-left text-base"></i> Volver al Listado
                </a>
                <button type="submit" form="audit_policy_form" class="kt-btn kt-btn-primary">
                    <i class="ki-filled ki-check text-base"></i> {{ $policy->exists ? 'Actualizar Política' : 'Guardar Política' }}
                </button>
            </div>
        </div>
    </div>

    {{-- Contenido Principal (Full-Width limpio y holgado como users/form.blade.php) --}}
    <div class="kt-container-fixed pb-10">
        <div class="grid gap-5 lg:gap-7.5">
            @if($errors->any())
                <div class="kt-card" style="border: 1px solid #f1416c; background-color: #fff5f8;">
                    <div class="kt-card-content p-5 text-sm text-destructive">
                        <strong class="block mb-2">Revisa los siguientes errores de validación:</strong>
                        <ul class="list-disc list-inside space-y-1">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <form action="{{ $policy->exists ? route('admin.auditoria.politicas.update', $policy->id) : route('admin.auditoria.politicas.store') }}"
                  method="POST"
                  id="audit_policy_form"
                  class="grid gap-5 lg:gap-7.5">
                @csrf
                @if($policy->exists)
                    @method('PUT')
                @endif

                {{-- SECCIÓN 1: IDENTIFICACIÓN Y ALCANCE --}}
                <div class="kt-card">
                    <div class="kt-card-header flex-wrap gap-4 py-4" style="height: auto;">
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-setting-2 text-base"></i>
                            </span>
                            <div>
                                <h3 class="kt-card-title text-sm">1. Identificación y Alcance (Scope)</h3>
                                <span class="text-xs text-secondary-foreground">Define a qué permiso, módulo o evento aplica esta política</span>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-5">
                            <label class="kt-label text-sm">
                                <input type="checkbox" name="is_active" value="1" class="kt-switch kt-switch-sm" @checked(old('is_active', $policy->is_active ?? true))>
                                Política Activa
                            </label>
                            <label class="kt-label text-sm">
                                <input type="checkbox" name="is_auditable" value="1" class="kt-switch kt-switch-sm" @checked(old('is_auditable', $policy->is_auditable ?? true))>
                                Auditable
                            </label>
                        </div>
                    </div>

                    <div class="kt-card-content p-5 lg:p-7.5 grid gap-6">
                        <div class="policy-form-row">
                            <label class="policy-form-label" for="policy_name_input">Nombre de la Política *</label>
                            <div class="policy-form-control">
                                <input id="policy_name_input" type="text" name="name" class="kt-input w-full" value="{{ old('name', $policy->name) }}" required placeholder="Ej. Diff Usuarios Críticos">
                                <span class="text-xs text-secondary-foreground">Nombre descriptivo para identificar la regla en el catálogo administrativo.</span>
                            </div>
                        </div>

                        <div class="policy-form-row">
                            <label class="policy-form-label" for="scope_type_select">Tipo de Alcance *</label>
                            <div class="policy-form-control">
                                <select name="scope_type"
                                        id="scope_type_select"
                                        class="kt-select"
                                        data-kt-select="true"
                                        data-placeholder="Seleccionar alcance"
                                        data-kt-select-placeholder="Seleccionar alcance"
                                        data-kt-select-config='{"optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'
                                        required>
                                    @foreach($scopes as $scope)
                                        <option value="{{ $scope->value }}" @selected($currentScope === $scope->value)>{{ $scope->label() }}</option>
                                    @endforeach
                                </select>
                                <span class="text-xs text-secondary-foreground">Precedencia de resolución: Evento / Permiso &rarr; Módulo &rarr; Global.</span>
                            </div>
                        </div>

                        {{-- Target dinámico: Permiso RBAC --}}
                        <div id="scope_field_permission" class="policy-form-row {{ $currentScope === 'permission' ? '' : 'hidden' }}">
                            <label class="policy-form-label" for="permission_slug_select">Permiso RBAC *</label>
                            <div class="policy-form-control">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <label class="kt-input w-full">
                                        <i class="ki-filled ki-magnifier"></i>
                                        <input type="text" id="permission_ajax_search" placeholder="Filtrar permisos auditables vía AJAX...">
                                    </label>
                                    <div>
                                        <select name="permission_slug"
                                                id="permission_slug_select"
                                                class="kt-select"
                                                data-kt-select="true"
                                                data-placeholder="Selecciona un permiso auditable..."
                                                data-kt-select-placeholder="Selecciona un permiso auditable..."
                                                data-kt-select-config='{"enableSearch": true, "searchPlaceholder": "Buscar permiso...", "optionsClass": "kt-scrollable overflow-auto max-h-[250px]"}'>
                                            <option value="">Selecciona un permiso auditable...</option>
                                            @foreach($auditablePermissions as $perm)
                                                <option value="{{ $perm->slug }}" @selected(old('permission_slug', $policy->permission_slug) === $perm->slug)>
                                                    {{ $perm->slug }} — {{ $perm->name }} ({{ $perm->module }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <span class="text-xs text-secondary-foreground">Solo se listan permisos con <code>auditable = 1</code> en la tabla <code>permissions</code>.</span>
                            </div>
                        </div>

                        {{-- Target dinámico: Módulo --}}
                        <div id="scope_field_module" class="policy-form-row {{ $currentScope === 'module' ? '' : 'hidden' }}">
                            <label class="policy-form-label" for="policy_module_input">Módulo *</label>
                            <div class="policy-form-control">
                                <input id="policy_module_input" list="audit_modules_list" type="text" name="module" class="kt-input w-full" value="{{ old('module', $policy->module) }}" placeholder="Ej. Gestión de Usuarios, Legal y Compliance, SSO">
                                <datalist id="audit_modules_list">
                                    @foreach($modules as $mod)
                                        <option value="{{ $mod }}"></option>
                                    @endforeach
                                </datalist>
                                <span class="text-xs text-secondary-foreground">Aplica a todos los permisos del módulo que no tengan una política específica.</span>
                            </div>
                        </div>

                        {{-- Target dinámico: Evento Explícito --}}
                        <div id="scope_field_event" class="policy-form-row {{ $currentScope === 'event' ? '' : 'hidden' }}">
                            <label class="policy-form-label" for="policy_event_input">Clave de Evento Explícito *</label>
                            <div class="policy-form-control">
                                <input id="policy_event_input" type="text" name="event_key" class="kt-input w-full font-mono" value="{{ old('event_key', $policy->event_key) }}" placeholder="Ej. auditar:intento_login o audit.record.exported">
                                <span class="text-xs text-secondary-foreground">Usado por middleware <code>auditar:accion</code>, jobs de Horizon o comandos CLI.</span>
                            </div>
                        </div>

                        <div class="policy-form-row">
                            <label class="policy-form-label" for="policy_description_input">Descripción / Justificación</label>
                            <div class="policy-form-control">
                                <textarea id="policy_description_input" name="description" rows="2" class="kt-input w-full" style="height: auto; padding-top: 0.6rem; padding-bottom: 0.6rem;" placeholder="Justificación operativa o requisito normativo (ISO 27001, GDPR, LFPDPPP, SOC 2)">{{ old('description', $policy->description) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- SECCIÓN 2: MODO DE CAPTURA Y REGLAS DE CAMPOS --}}
                <div class="kt-card">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex items-center justify-center size-8 rounded-lg bg-info/10 text-info">
                                <i class="ki-filled ki-shield-search text-base"></i>
                            </span>
                            <div>
                                <h3 class="kt-card-title text-sm">2. Modo de Captura y Reglas de Campos (PII)</h3>
                                <span class="text-xs text-secondary-foreground">Controla qué atributos se conservan, se excluyen o se enmascaran en MongoDB</span>
                            </div>
                        </div>
                    </div>

                    <div class="kt-card-content p-5 lg:p-7.5 grid gap-6">
                        <div class="policy-form-row">
                            <span class="policy-form-label">Modo de Captura *</span>
                            <div class="policy-form-control">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    @foreach($captureModes as $mode)
                                        <label class="policy-mode-card">
                                            <input type="radio" name="capture_mode" value="{{ $mode->value }}" class="mt-1" @checked($currentMode === $mode->value)>
                                            <div class="flex flex-col gap-1">
                                                <span class="text-sm font-semibold text-mono">{{ $mode->label() }}</span>
                                                <span class="text-xs text-secondary-foreground leading-relaxed">
                                                    @switch($mode->value)
                                                        @case('metadata_only') Guarda quién, cuándo, IP y ruta sin almacenar <code>payload</code>. @break
                                                        @case('payload_filtered') Guarda datos de entrada aplicando <em>allowlist</em>, <em>denylist</em> y redacción PII. @break
                                                        @case('diff_antes_despues') Captura exclusivamente los atributos modificados (Antes vs. Después). @break
                                                        @case('full_sanitized') Guarda <code>payload</code>, cabeceras seguras y <code>diff</code> sanitizados. @break
                                                    @endswitch
                                                </span>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div style="border-top: 1px solid #dbdfe9;"></div>

                        {{-- Allowlist --}}
                        <div class="policy-form-row" data-chip-field="allowlist">
                            <label class="policy-form-label">Campos Permitidos<br><span class="text-xs font-normal text-secondary-foreground">(Allowlist)</span></label>
                            <div class="policy-form-control">
                                <div class="policy-chip-tray chip-container"></div>
                                <div class="flex flex-wrap sm:flex-nowrap gap-2.5">
                                    <input type="text" class="kt-input flex-1 chip-input text-xs font-mono" placeholder="Ej. nombres, direccion.ciudad, items.*.sku (Enter para agregar)">
                                    <button type="button" class="kt-btn kt-btn-sm kt-btn-outline chip-add-btn">
                                        <i class="ki-filled ki-plus text-xs"></i> Agregar
                                    </button>
                                </div>
                                <span class="text-xs text-secondary-foreground">Si se deja vacío, se conservan todos los campos excepto los indicados en Denylist.</span>
                                <input type="hidden" name="allowlist" id="hidden_allowlist" value="{{ json_encode(is_array($allowlistInit) ? array_values($allowlistInit) : []) }}">
                            </div>
                        </div>

                        {{-- Denylist --}}
                        <div class="policy-form-row" data-chip-field="denylist">
                            <label class="policy-form-label">Campos Excluidos<br><span class="text-xs font-normal text-secondary-foreground">(Denylist)</span></label>
                            <div class="policy-form-control">
                                <div class="policy-chip-tray chip-container"></div>
                                <div class="flex flex-wrap sm:flex-nowrap gap-2.5">
                                    <input type="text" class="kt-input flex-1 chip-input text-xs font-mono" placeholder="Ej. password, secret, api_key, cvv (Enter para agregar)">
                                    <button type="button" class="kt-btn kt-btn-sm kt-btn-outline chip-add-btn">
                                        <i class="ki-filled ki-plus text-xs"></i> Agregar
                                    </button>
                                </div>
                                <span class="text-xs text-secondary-foreground">Claves eliminadas recursivamente que nunca se persistirán en MongoDB.</span>
                                <input type="hidden" name="denylist" id="hidden_denylist" value="{{ json_encode(is_array($denylistInit) ? array_values($denylistInit) : []) }}">
                            </div>
                        </div>

                        {{-- Masked PII --}}
                        <div class="policy-form-row" data-chip-field="masked_fields">
                            <label class="policy-form-label">Campos a Enmascarar<br><span class="text-xs font-normal text-secondary-foreground">(PII / Ofuscación)</span></label>
                            <div class="policy-form-control">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <label class="kt-label text-xs">
                                        <input type="checkbox" name="inherit_global_pii" id="chk_inherit_pii" value="1" class="kt-switch kt-switch-sm" @checked(old('inherit_global_pii', $policy->inherit_global_pii ?? true))>
                                        Heredar <code>security_pii_fields</code> globales ({{ implode(', ', $globalPiiFields) ?: 'vacío' }})
                                    </label>
                                </div>
                                <div class="policy-chip-tray chip-container"></div>
                                <div class="flex flex-wrap sm:flex-nowrap gap-2.5">
                                    <input type="text" class="kt-input flex-1 chip-input text-xs font-mono" placeholder="Ej. correo, telefono_movil, curp, rfc (Enter para agregar)">
                                    <button type="button" class="kt-btn kt-btn-sm kt-btn-outline chip-add-btn">
                                        <i class="ki-filled ki-plus text-xs"></i> Agregar
                                    </button>
                                </div>
                                <span class="text-xs text-secondary-foreground">Los valores se guardarán parcialmente ofuscados (ej. <code>c***@dominio.com</code>, <code>****1234</code>).</span>
                                <input type="hidden" name="masked_fields" id="hidden_masked_fields" value="{{ json_encode(is_array($maskedInit) ? array_values($maskedInit) : []) }}">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- SECCIÓN 3: PARÁMETROS OPERATIVOS Y NORMATIVOS --}}
                <div class="kt-card">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex items-center justify-center size-8 rounded-lg bg-success/10 text-success">
                                <i class="ki-filled ki-calendar-tick text-base"></i>
                            </span>
                            <div>
                                <h3 class="kt-card-title text-sm">3. Muestreo, Retención y Legal Hold</h3>
                                <span class="text-xs text-secondary-foreground">Gobierno de volumen en consultas GET y plazo de conservación normativa</span>
                            </div>
                        </div>
                    </div>

                    <div class="kt-card-content p-5 lg:p-7.5 grid gap-6">
                        <div class="policy-form-row">
                            <label class="policy-form-label" for="input_sampling_rate">Muestreo GET (%)</label>
                            <div class="policy-form-control">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                                    <div class="flex flex-col gap-1.5">
                                        <span class="text-xs font-medium text-secondary-foreground">Porcentaje GET (1% - 100%)</span>
                                        <input id="input_sampling_rate" type="number" name="sampling_rate" min="1" max="100" class="kt-input w-full" value="{{ old('sampling_rate', $policy->sampling_rate ?? 100) }}" required>
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <span class="text-xs font-medium text-secondary-foreground">Retención en días (vacío = {{ $globalRetentionInt }}d)</span>
                                        <input type="number" name="retention_days" min="1" max="36500" class="kt-input w-full" value="{{ old('retention_days', $policy->retention_days) }}" placeholder="{{ $globalRetentionInt }}">
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <span class="text-xs font-medium text-secondary-foreground">Prioridad de desempate</span>
                                        <input type="number" name="priority" min="0" max="65535" class="kt-input w-full" value="{{ old('priority', $policy->priority ?? 0) }}">
                                    </div>
                                </div>
                                <span class="text-xs text-secondary-foreground">Las operaciones de mutación (POST, PUT, PATCH, DELETE) se auditan siempre al 100%.</span>
                            </div>
                        </div>

                        <div class="policy-form-row">
                            <span class="policy-form-label">Protección Legal Hold</span>
                            <div class="policy-form-control">
                                <label class="kt-label text-sm">
                                    <input type="checkbox" name="legal_hold_default" value="1" class="kt-switch kt-switch-sm" @checked(old('legal_hold_default', $policy->legal_hold_default ?? false))>
                                    Marcar eventos generados bajo esta política con <strong>Legal Hold por defecto</strong> (inmunes a purga programada)
                                </label>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-5" style="border-top: 1px solid #dbdfe9;">
                            <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-outline">Cancelar</a>
                            <button type="submit" class="kt-btn kt-btn-primary">
                                <i class="ki-filled ki-check text-base"></i> {{ $policy->exists ? 'Actualizar Política' : 'Guardar Política' }}
                            </button>
                        </div>
                    </div>
                </div>
            </form>

            {{-- SECCIÓN 4: SANDBOX DE SANITIZACIÓN EN VIVO (Ancho completo, 2 columnas cómodas) --}}
            <div class="kt-card">
                <div class="kt-card-header flex-wrap gap-3 py-4" style="height: auto;">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex items-center justify-center size-8 rounded-lg bg-warning/10 text-warning">
                            <i class="ki-filled ki-code text-base"></i>
                        </span>
                        <div>
                            <h3 class="kt-card-title text-sm">Sandbox de Sanitización en Vivo</h3>
                            <span class="text-xs text-secondary-foreground">Pega un JSON de ejemplo y valida exactamente cómo quedará almacenado en MongoDB antes de guardar</span>
                        </div>
                    </div>
                    <button type="button" id="btn_run_sandbox" class="kt-btn kt-btn-sm kt-btn-primary">
                        <i class="ki-filled ki-verify text-sm"></i> Probar Sanitización
                    </button>
                </div>

                <div class="kt-card-content p-5 lg:p-7.5">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div class="flex flex-col gap-4" style="min-width: 0;">
                            <div class="flex flex-col gap-1.5">
                                <label class="text-xs font-semibold text-secondary-foreground uppercase">JSON de Entrada (Ejemplo)</label>
                                <textarea id="sandbox_input_json" rows="9" class="kt-input w-full font-mono text-xs" style="height: auto; padding: 0.75rem; line-height: 1.5;">{
  "nombres": "Carlos",
  "correo": "carlos.perez@dominio.com",
  "telefono_movil": "+52 55 1234 5678",
  "rfc": "XAXX010101000",
  "password": "MiPasswordSecreta123",
  "token": "eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiI0MiJ9.firma123456"
}</textarea>
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <label class="text-xs font-semibold text-secondary-foreground uppercase">URL de Ejemplo (Opcional)</label>
                                <input type="text" id="sandbox_input_url" class="kt-input w-full font-mono text-xs" value="https://manuti.local/usuarios?correo=ana@test.com&token=abc123&page=1">
                            </div>
                        </div>

                        <div class="flex flex-col gap-3" style="min-width: 0;">
                            <label class="text-xs font-semibold text-secondary-foreground uppercase">Vista Previa en MongoDB</label>
                            <div id="sandbox_placeholder" class="flex flex-col items-center justify-center rounded-lg p-8 text-center text-xs text-secondary-foreground" style="border: 1px dashed #dbdfe9; min-height: 15rem;">
                                <i class="ki-filled ki-code text-2xl text-muted-foreground mb-2"></i>
                                Presiona <strong>"Probar Sanitización"</strong> para simular la política actual sobre el JSON y URL de ejemplo.
                            </div>
                            <div id="sandbox_output_wrapper" class="hidden flex flex-col gap-3">
                                <pre id="sandbox_output_json" class="policy-sandbox-pre"></pre>
                                <div id="sandbox_redacted_badges" class="flex flex-wrap gap-1.5 text-xs"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            // 1. Mostrar/Ocultar controles según Alcance (Scope)
            const scopeSelect = document.getElementById('scope_type_select');
            const scopeBlocks = {
                permission: document.getElementById('scope_field_permission'),
                module: document.getElementById('scope_field_module'),
                event: document.getElementById('scope_field_event'),
            };
            function syncScopeBlocks() {
                const val = scopeSelect.value;
                Object.entries(scopeBlocks).forEach(([key, el]) => {
                    if (!el) return;
                    el.classList.toggle('hidden', key !== val);
                });
            }
            scopeSelect?.addEventListener('change', syncScopeBlocks);

            // 2. Buscador AJAX sobre permisos con auditable = 1
            const permSearchInput = document.getElementById('permission_ajax_search');
            const permSelect = document.getElementById('permission_slug_select');
            let searchTimer = null;
            permSearchInput?.addEventListener('input', function () {
                clearTimeout(searchTimer);
                const q = this.value.trim();
                searchTimer = setTimeout(async () => {
                    try {
                        const res = await fetch('{{ route('admin.auditoria.politicas.permissions.search') }}?q=' + encodeURIComponent(q), {
                            headers: { 'Accept': 'application/json' },
                        });
                        const data = await res.json();
                        const current = permSelect.value;
                        permSelect.innerHTML = '<option value="">Selecciona un permiso auditable...</option>';
                        (data.items || []).forEach((item) => {
                            const opt = document.createElement('option');
                            opt.value = item.slug;
                            opt.textContent = `${item.slug} — ${item.name} (${item.module})`;
                            if (item.slug === current) opt.selected = true;
                            permSelect.appendChild(opt);
                        });
                        if (typeof window.KTSelect !== 'undefined') {
                            const inst = window.KTSelect.getInstance(permSelect);
                            if (inst && typeof inst.update === 'function') {
                                inst.update();
                            }
                        }
                    } catch (e) {}
                }, 250);
            });

            // 3. Constructor Visual de Chips (Allowlist / Denylist / Masked PII)
            const chipState = {};
            document.querySelectorAll('[data-chip-field]').forEach((wrapper) => {
                const field = wrapper.dataset.chipField;
                const hiddenInput = document.getElementById('hidden_' + field);
                const container = wrapper.querySelector('.chip-container');
                const input = wrapper.querySelector('.chip-input');
                const addBtn = wrapper.querySelector('.chip-add-btn');

                let items = [];
                try {
                    const parsed = JSON.parse(hiddenInput.value || '[]');
                    if (Array.isArray(parsed)) items = parsed.filter((v) => typeof v === 'string' && v.trim() !== '');
                } catch (e) {}
                chipState[field] = items;

                function render() {
                    hiddenInput.value = JSON.stringify(chipState[field]);
                    container.innerHTML = '';
                    if (chipState[field].length === 0) {
                        container.innerHTML = '<span class="text-xs text-muted-foreground px-1">Sin campos agregados</span>';
                        return;
                    }
                    chipState[field].forEach((val, idx) => {
                        const badge = document.createElement('span');
                        badge.className = 'policy-chip';
                        badge.innerHTML = `<span>${val}</span><button type="button" style="cursor:pointer; font-weight:700;" aria-label="Quitar">&times;</button>`;
                        badge.querySelector('button').addEventListener('click', () => {
                            chipState[field].splice(idx, 1);
                            render();
                        });
                        container.appendChild(badge);
                    });
                }

                function addFromInput() {
                    const raw = input.value.trim();
                    if (!raw) return;
                    raw.split(',').map((s) => s.trim()).filter(Boolean).forEach((token) => {
                        if (!chipState[field].includes(token)) {
                            chipState[field].push(token);
                        }
                    });
                    input.value = '';
                    render();
                }

                addBtn?.addEventListener('click', addFromInput);
                input?.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        addFromInput();
                    }
                });

                render();
            });

            // 4. Sandbox de Sanitización en Vivo
            const btnSandbox = document.getElementById('btn_run_sandbox');
            const placeholderEl = document.getElementById('sandbox_placeholder');
            const outWrap = document.getElementById('sandbox_output_wrapper');
            const outPre = document.getElementById('sandbox_output_json');
            const outBadges = document.getElementById('sandbox_redacted_badges');

            btnSandbox?.addEventListener('click', async function () {
                const selectedMode = document.querySelector('input[name="capture_mode"]:checked')?.value || 'payload_filtered';
                btnSandbox.disabled = true;

                try {
                    const res = await fetch('{{ route('admin.auditoria.politicas.sandbox') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            capture_mode: selectedMode,
                            allowlist: chipState.allowlist || [],
                            denylist: chipState.denylist || [],
                            masked_fields: chipState.masked_fields || [],
                            inherit_global_pii: document.getElementById('chk_inherit_pii')?.checked ?? true,
                            sample_json: document.getElementById('sandbox_input_json')?.value || '{}',
                            sample_url: document.getElementById('sandbox_input_url')?.value || '',
                        }),
                    });

                    const data = await res.json();
                    if (!res.ok || !data.ok) {
                        throw new Error(data.message || 'No se pudo simular la sanitización.');
                    }

                    placeholderEl?.classList.add('hidden');
                    outWrap?.classList.remove('hidden');
                    outPre.textContent = JSON.stringify({
                        modo_captura: data.capture_mode,
                        url: data.sanitized_url,
                        payload: data.sanitized_payload,
                    }, null, 2);

                    outBadges.innerHTML = '';
                    (data.redacted_fields || []).forEach((f) => {
                        const s = document.createElement('span');
                        s.className = 'kt-badge kt-badge-sm kt-badge-outline kt-badge-warning font-mono';
                        s.textContent = 'redactado: ' + f;
                        outBadges.appendChild(s);
                    });
                } catch (err) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire('Error en Sandbox', err.message || 'JSON inválido', 'error');
                    }
                } finally {
                    btnSandbox.disabled = false;
                }
            });
        })();
    </script>
    @endpush
@endsection
