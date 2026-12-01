@extends('layouts.backend.base')

@section('content')
    @php
        $currentScope = old('scope_type', $policy->scope_type instanceof \App\Enums\AuditPolicyScope ? $policy->scope_type->value : 'permission');
        $currentMode = old('capture_mode', $policy->capture_mode instanceof \App\Enums\AuditCaptureMode ? $policy->capture_mode->value : 'payload_filtered');
        $allowlistInit = old('allowlist', $policy->allowlist ?? []);
        $denylistInit = old('denylist', $policy->denylist ?? []);
        $maskedInit = old('masked_fields', $policy->masked_fields ?? []);
    @endphp

    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <h1 class="text-xl font-medium leading-none text-mono">{{ $pageTitle }}</h1>
                <span class="text-sm text-secondary-foreground">
                    Configura el comportamiento dinámico del motor sin modificar la tabla <code>permissions</code>
                </span>
            </div>
            <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-outline">Volver al Listado</a>
        </div>
    </div>

    <div class="kt-container-fixed">
        @if($errors->any())
            <div class="mb-5 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                <strong class="block mb-1">Revisa los siguientes errores:</strong>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            {{-- Formulario Principal --}}
            <form action="{{ $policy->exists ? route('admin.auditoria.politicas.update', $policy->id) : route('admin.auditoria.politicas.store') }}"
                  method="POST"
                  id="audit_policy_form"
                  class="xl:col-span-2 space-y-6">
                @csrf
                @if($policy->exists)
                    @method('PUT')
                @endif

                {{-- Bloque 1: Identificación y Alcance --}}
                <div class="kt-card p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-border pb-3">
                        <h3 class="font-semibold text-sm text-mono">1. Identificación y Alcance (Scope)</h3>
                        <div class="flex items-center gap-4">
                            <label class="kt-label text-xs">
                                <input type="checkbox" name="is_active" value="1" class="kt-switch kt-switch-sm" @checked(old('is_active', $policy->is_active ?? true))>
                                Activa
                            </label>
                            <label class="kt-label text-xs">
                                <input type="checkbox" name="is_auditable" value="1" class="kt-switch kt-switch-sm" @checked(old('is_auditable', $policy->is_auditable ?? true))>
                                Auditable
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="kt-form-label text-xs mb-1 block">Nombre de la Política *</label>
                            <input type="text" name="name" class="kt-input w-full" value="{{ old('name', $policy->name) }}" required placeholder="Ej. Diff Usuarios Críticos">
                        </div>
                        <div>
                            <label class="kt-form-label text-xs mb-1 block">Tipo de Alcance *</label>
                            <select name="scope_type" id="scope_type_select" class="kt-select w-full" required>
                                @foreach($scopes as $scope)
                                    <option value="{{ $scope->value }}" @selected($currentScope === $scope->value)>{{ $scope->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Selector dinámico por Scope --}}
                    <div id="scope_field_permission" class="space-y-2 {{ $currentScope === 'permission' ? '' : 'hidden' }}">
                        <label class="kt-form-label text-xs block">Permiso RBAC (solo permisos con <code>auditable = 1</code>) *</label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <input type="text" id="permission_ajax_search" class="kt-input w-full" placeholder="Filtrar permisos auditables vía AJAX...">
                            <select name="permission_slug" id="permission_slug_select" class="kt-select w-full">
                                <option value="">Selecciona un permiso...</option>
                                @foreach($auditablePermissions as $perm)
                                    <option value="{{ $perm->slug }}" @selected(old('permission_slug', $policy->permission_slug) === $perm->slug)>
                                        {{ $perm->slug }} — {{ $perm->name }} ({{ $perm->module }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div id="scope_field_module" class="{{ $currentScope === 'module' ? '' : 'hidden' }}">
                        <label class="kt-form-label text-xs mb-1 block">Módulo *</label>
                        <input list="audit_modules_list" type="text" name="module" class="kt-input w-full" value="{{ old('module', $policy->module) }}" placeholder="Ej. Gestión de Usuarios, Legal y Compliance, SSO">
                        <datalist id="audit_modules_list">
                            @foreach($modules as $mod)
                                <option value="{{ $mod }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    <div id="scope_field_event" class="{{ $currentScope === 'event' ? '' : 'hidden' }}">
                        <label class="kt-form-label text-xs mb-1 block">Clave de Evento Explícito *</label>
                        <input type="text" name="event_key" class="kt-input w-full font-mono" value="{{ old('event_key', $policy->event_key) }}" placeholder="Ej. auditar:intento_login o audit.record.exported">
                    </div>

                    <div>
                        <label class="kt-form-label text-xs mb-1 block">Descripción / Justificación Normativa</label>
                        <textarea name="description" rows="2" class="kt-input w-full" placeholder="Motivo de negocio o requisito ISO 27001 / GDPR / LFPDPPP">{{ old('description', $policy->description) }}</textarea>
                    </div>
                </div>

                {{-- Bloque 2: Modo de Captura y Constructor Visual de Campos (Chips) --}}
                <div class="kt-card p-6 space-y-5">
                    <h3 class="font-semibold text-sm text-mono border-b border-border pb-3">2. Modo de Captura y Reglas de Campos</h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        @foreach($captureModes as $mode)
                            <label class="flex items-start gap-3 p-3.5 rounded-lg border border-border cursor-pointer hover:bg-gray-50">
                                <input type="radio" name="capture_mode" value="{{ $mode->value }}" class="mt-1" @checked($currentMode === $mode->value)>
                                <div>
                                    <div class="text-sm font-medium text-mono">{{ $mode->label() }}</div>
                                    <div class="text-xs text-secondary-foreground">
                                        @switch($mode->value)
                                            @case('metadata_only') Guarda quién, cuándo, IP y ruta sin payload. @break
                                            @case('payload_filtered') Guarda datos de entrada aplicando allowlist/denylist y PII. @break
                                            @case('diff_antes_despues') Captura exclusivamente cambios Antes vs. Después en memoria. @break
                                            @case('full_sanitized') Guarda payload, cabeceras seguras y diff Antes/Después sanitizados. @break
                                        @endswitch
                                    </div>
                                </div>
                            </label>
                        @endforeach
                    </div>

                    {{-- Chips: Allowlist --}}
                    <div class="space-y-1.5" data-chip-field="allowlist">
                        <label class="kt-form-label text-xs block">Campos Permitidos (Allowlist) <span class="text-secondary-foreground font-normal">— vacío = permitir todos excepto denylist</span></label>
                        <div class="flex flex-wrap gap-1.5 min-h-[38px] p-2 rounded-lg border border-border bg-white chip-container"></div>
                        <div class="flex gap-2">
                            <input type="text" class="kt-input flex-1 chip-input text-xs font-mono" placeholder="Escribe un campo (ej. nombres, direccion.ciudad) y presiona Enter">
                            <button type="button" class="kt-btn kt-btn-sm kt-btn-outline chip-add-btn">Agregar</button>
                        </div>
                        <input type="hidden" name="allowlist" id="hidden_allowlist" value="{{ json_encode(is_array($allowlistInit) ? array_values($allowlistInit) : []) }}">
                    </div>

                    {{-- Chips: Denylist --}}
                    <div class="space-y-1.5" data-chip-field="denylist">
                        <label class="kt-form-label text-xs block">Campos Excluidos (Denylist) <span class="text-secondary-foreground font-normal">— nunca se envían a MongoDB</span></label>
                        <div class="flex flex-wrap gap-1.5 min-h-[38px] p-2 rounded-lg border border-border bg-white chip-container"></div>
                        <div class="flex gap-2">
                            <input type="text" class="kt-input flex-1 chip-input text-xs font-mono" placeholder="Ej. password, secret, api_key, cvv">
                            <button type="button" class="kt-btn kt-btn-sm kt-btn-outline chip-add-btn">Agregar</button>
                        </div>
                        <input type="hidden" name="denylist" id="hidden_denylist" value="{{ json_encode(is_array($denylistInit) ? array_values($denylistInit) : []) }}">
                    </div>

                    {{-- Chips: Masked PII --}}
                    <div class="space-y-1.5" data-chip-field="masked_fields">
                        <div class="flex items-center justify-between">
                            <label class="kt-form-label text-xs">Campos a Enmascarar (PII)</label>
                            <label class="kt-label text-xs">
                                <input type="checkbox" name="inherit_global_pii" id="chk_inherit_pii" value="1" class="kt-switch kt-switch-sm" @checked(old('inherit_global_pii', $policy->inherit_global_pii ?? true))>
                                Heredar <code>security_pii_fields</code> ({{ implode(', ', $globalPiiFields) ?: 'vacío' }})
                            </label>
                        </div>
                        <div class="flex flex-wrap gap-1.5 min-h-[38px] p-2 rounded-lg border border-border bg-white chip-container"></div>
                        <div class="flex gap-2">
                            <input type="text" class="kt-input flex-1 chip-input text-xs font-mono" placeholder="Ej. correo, telefono_movil, curp, rfc">
                            <button type="button" class="kt-btn kt-btn-sm kt-btn-outline chip-add-btn">Agregar</button>
                        </div>
                        <input type="hidden" name="masked_fields" id="hidden_masked_fields" value="{{ json_encode(is_array($maskedInit) ? array_values($maskedInit) : []) }}">
                    </div>
                </div>

                {{-- Bloque 3: Parámetros Operativos y Normativos --}}
                <div class="kt-card p-6 space-y-4">
                    <h3 class="font-semibold text-sm text-mono border-b border-border pb-3">3. Muestreo, Retención y Legal Hold</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="kt-form-label text-xs mb-1 block">Muestreo GET (1% - 100%)</label>
                            <input type="number" name="sampling_rate" min="1" max="100" class="kt-input w-full" value="{{ old('sampling_rate', $policy->sampling_rate ?? 100) }}" required>
                        </div>
                        <div>
                            <label class="kt-form-label text-xs mb-1 block">Retención en días (vacío = {{ $globalRetentionInt }}d)</label>
                            <input type="number" name="retention_days" min="1" max="36500" class="kt-input w-full" value="{{ old('retention_days', $policy->retention_days) }}" placeholder="{{ $globalRetentionInt }}">
                        </div>
                        <div>
                            <label class="kt-form-label text-xs mb-1 block">Prioridad de desempate</label>
                            <input type="number" name="priority" min="0" max="65535" class="kt-input w-full" value="{{ old('priority', $policy->priority ?? 0) }}">
                        </div>
                    </div>

                    <label class="kt-label text-xs pt-2">
                        <input type="checkbox" name="legal_hold_default" value="1" class="kt-switch kt-switch-sm" @checked(old('legal_hold_default', $policy->legal_hold_default ?? false))>
                        Marcar eventos generados bajo esta política con <strong>Legal Hold por defecto</strong> (inmunes a purga programada)
                    </label>

                    <div class="flex justify-end gap-2.5 pt-4 border-t border-border">
                        <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-outline">Cancelar</a>
                        <button type="submit" class="kt-btn kt-btn-primary">
                            <i class="ki-filled ki-check"></i> {{ $policy->exists ? 'Actualizar Política' : 'Guardar Política' }}
                        </button>
                    </div>
                </div>
            </form>

            {{-- Panel Lateral: Sandbox de Sanitización en Vivo --}}
            <div class="space-y-5">
                <div class="kt-card p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-border pb-3">
                        <h3 class="font-semibold text-sm text-mono">Sandbox de Sanitización en Vivo</h3>
                        <span class="px-2 py-0.5 rounded text-[11px] bg-indigo-50 text-indigo-700 font-medium">Preview MongoDB</span>
                    </div>
                    <p class="text-xs text-secondary-foreground">
                        Pega un JSON de ejemplo y prueba exactamente cómo quedará almacenado en MongoDB con las reglas del formulario.
                    </p>

                    <div>
                        <label class="text-xs font-medium block mb-1">JSON de entrada</label>
                        <textarea id="sandbox_input_json" rows="8" class="kt-input w-full font-mono text-xs">{
  "nombres": "Carlos",
  "correo": "carlos.perez@dominio.com",
  "telefono_movil": "+52 55 1234 5678",
  "rfc": "XAXX010101000",
  "password": "MiPasswordSecreta123",
  "token": "eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiI0MiJ9.firma123456"
}</textarea>
                    </div>

                    <div>
                        <label class="text-xs font-medium block mb-1">URL de ejemplo (opcional)</label>
                        <input type="text" id="sandbox_input_url" class="kt-input w-full font-mono text-xs" value="https://manuti.local/usuarios?correo=ana@test.com&token=abc123&page=1">
                    </div>

                    <button type="button" id="btn_run_sandbox" class="kt-btn kt-btn-primary w-full justify-center">
                        <i class="ki-filled ki-flask"></i> Probar Sanitización
                    </button>

                    <div id="sandbox_output_wrapper" class="hidden space-y-2 pt-2 border-t border-border">
                        <div class="text-xs font-semibold text-mono">Resultado en MongoDB:</div>
                        <pre id="sandbox_output_json" class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs font-mono whitespace-pre-wrap break-all max-h-64 overflow-y-auto"></pre>
                        <div id="sandbox_redacted_badges" class="flex flex-wrap gap-1 text-[11px]"></div>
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
                        permSelect.innerHTML = '<option value="">Selecciona un permiso...</option>';
                        (data.items || []).forEach((item) => {
                            const opt = document.createElement('option');
                            opt.value = item.slug;
                            opt.textContent = `${item.slug} — ${item.name} (${item.module})`;
                            if (item.slug === current) opt.selected = true;
                            permSelect.appendChild(opt);
                        });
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
                        container.innerHTML = '<span class="text-xs text-gray-400 self-center px-1">Sin campos agregados</span>';
                        return;
                    }
                    chipState[field].forEach((val, idx) => {
                        const badge = document.createElement('span');
                        badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-mono bg-blue-50 text-blue-800 border border-blue-200';
                        badge.innerHTML = `<span>${val}</span><button type="button" class="text-blue-600 hover:text-red-600 font-bold">&times;</button>`;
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

                    outWrap.classList.remove('hidden');
                    outPre.textContent = JSON.stringify({
                        modo_captura: data.capture_mode,
                        url: data.sanitized_url,
                        payload: data.sanitized_payload,
                    }, null, 2);

                    outBadges.innerHTML = '';
                    (data.redacted_fields || []).forEach((f) => {
                        const s = document.createElement('span');
                        s.className = 'px-2 py-0.5 rounded bg-amber-100 text-amber-900 font-mono';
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
