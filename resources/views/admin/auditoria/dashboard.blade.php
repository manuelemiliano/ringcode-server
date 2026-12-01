@extends('layouts.backend.base')

@section('content')
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <h1 class="text-xl font-medium leading-none text-mono">
                    Tablero Ejecutivo y Salud de Auditoría
                </h1>
                <span class="text-sm text-secondary-foreground">
                    Monitoreo en tiempo real de MongoDB, colas Horizon, respaldo cifrado e integridad HMAC-SHA256
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @can('audit.search')
                    <a href="{{ route('admin.auditoria.bitacora') }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-magnifier"></i> Explorador Forense
                    </a>
                @endcan
                @can('audit.policies.manage')
                    <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-setting-2"></i> Políticas
                    </a>
                @endcan
                @can('audit.retention.manage')
                    <a href="{{ route('admin.auditoria.retencion.index') }}" class="kt-btn kt-btn-primary">
                        <i class="ki-filled ki-shield-tick"></i> Retención y Legal Hold
                    </a>
                @endcan
            </div>
        </div>
    </div>

    <div class="kt-container-fixed">
        {{-- Alerta crítica si MongoDB falla o hay respaldos pendientes en disco cifrado --}}
        @if(! $health['mongo']['connected'])
            <div class="mb-5 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                <strong>Alerta Crítica de MongoDB:</strong> No se pudo establecer conexión con la colección de auditoría.
                <span class="block text-xs mt-1 font-mono">{{ $health['mongo']['error'] }}</span>
            </div>
        @endif

        @if($health['fallback']['pending_count'] > 0)
            <div class="mb-5 flex flex-wrap items-center justify-between gap-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                <div>
                    <strong>Respaldo Cifrado Activo:</strong> Existen
                    <span class="font-bold">{{ $health['fallback']['pending_count'] }}</span>
                    eventos cifrados en disco pendientes de re-inyección hacia MongoDB.
                </div>
                <button type="button" id="btn_replay_fallback" class="kt-btn kt-btn-sm kt-btn-primary">
                    <i class="ki-filled ki-arrows-circle"></i> Re-inyectar ahora
                </button>
            </div>
        @endif

        {{-- KPIs Principales --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-7.5">
            <div class="kt-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium uppercase text-secondary-foreground">Total Eventos (MongoDB)</span>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                        <i class="ki-filled ki-chart-simple-2"></i>
                    </span>
                </div>
                <div class="mt-3 text-2xl font-semibold text-mono">{{ number_format($health['mongo']['total']) }}</div>
                <div class="mt-1 text-xs text-secondary-foreground">
                    Hoy: <strong>{{ number_format($health['mongo']['today']) }}</strong> · 24h: <strong>{{ number_format($health['mongo']['last_24h']) }}</strong>
                </div>
            </div>

            <div class="kt-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium uppercase text-secondary-foreground">Cola Horizon ({{ $health['queue']['queue_name'] }})</span>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg {{ $health['queue']['redis_connected'] ? 'bg-green-50 text-green-600' : 'bg-red-50 text-red-600' }}">
                        <i class="ki-filled ki-abstract-26"></i>
                    </span>
                </div>
                <div class="mt-3 text-2xl font-semibold text-mono">{{ number_format($health['queue']['pending_jobs']) }}</div>
                <div class="mt-1 text-xs text-secondary-foreground">
                    Redis: <strong>{{ $health['queue']['redis_connected'] ? 'Conectado' : 'Caído' }}</strong> · Fallidos: <strong class="{{ $health['queue']['failed_jobs'] > 0 ? 'text-red-600' : '' }}">{{ $health['queue']['failed_jobs'] }}</strong>
                </div>
            </div>

            <div class="kt-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium uppercase text-secondary-foreground">Políticas Dinámicas</span>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                        <i class="ki-filled ki-setting-3"></i>
                    </span>
                </div>
                <div class="mt-3 text-2xl font-semibold text-mono">{{ $health['policies']['active'] }} <span class="text-sm font-normal text-secondary-foreground">/ {{ $health['policies']['total'] }}</span></div>
                <div class="mt-1 text-xs text-secondary-foreground">
                    Permisos auditables: <strong>{{ $health['policies']['auditable_permissions'] }}</strong>
                </div>
            </div>

            <div class="kt-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium uppercase text-secondary-foreground">Integridad y Legal Hold</span>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                        <i class="ki-filled ki-shield-tick"></i>
                    </span>
                </div>
                <div class="mt-3 text-2xl font-semibold text-mono">{{ number_format($health['mongo']['signed_count']) }}</div>
                <div class="mt-1 text-xs text-secondary-foreground">
                    Firmados {{ $health['integrity']['algorithm'] }} · Legal Hold: <strong>{{ number_format($health['mongo']['legal_hold_count']) }}</strong>
                </div>
            </div>
        </div>

        {{-- Fila 2: Volumen 7 días + Verificación Criptográfica --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-7.5">
            <div class="kt-card lg:col-span-2">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Volumen de Eventos (Últimos 7 días)</h3>
                    <span class="text-xs text-secondary-foreground">Total 7d: <strong>{{ number_format($health['mongo']['last_7_days']) }}</strong></span>
                </div>
                <div class="kt-card-content p-5">
                    @php
                        $series = $health['mongo']['daily_series'];
                        $maxCount = 1;
                        foreach ($series as $pt) {
                            if ($pt['count'] > $maxCount) {
                                $maxCount = $pt['count'];
                            }
                        }
                    @endphp
                    @if(count($series) > 0)
                        <div class="grid grid-cols-7 gap-3 items-end h-44 pt-4">
                            @foreach($series as $point)
                                @php
                                    $pct = $point['count'] > 0 ? max(8, (int) round(($point['count'] / $maxCount) * 100)) : 4;
                                @endphp
                                <div class="flex flex-col items-center gap-1.5 h-full justify-end">
                                    <span class="text-xs font-medium text-gray-700">{{ $point['count'] }}</span>
                                    <div class="w-full max-w-[38px] rounded-t-md bg-blue-500/80 transition-all" style="height: {{ $pct }}%"></div>
                                    <span class="text-[11px] text-secondary-foreground">{{ substr($point['date'], 5) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-secondary-foreground py-8 text-center">Sin datos disponibles en MongoDB.</p>
                    @endif
                </div>
            </div>

            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Integridad de Cadena HMAC</h3>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $health['integrity']['enabled'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' }}">
                        {{ $health['integrity']['enabled'] ? 'Activo' : 'Inactivo' }}
                    </span>
                </div>
                <div class="kt-card-content p-5 flex flex-col gap-4">
                    <p class="text-xs text-secondary-foreground leading-relaxed">
                        Verifica criptográficamente la secuencia encadenada <code>prev_hash &rarr; hash</code>
                        ({{ $health['integrity']['algorithm'] }}) para detectar manipulaciones o borrados no autorizados.
                    </p>

                    <div id="integrity_result_box" class="hidden rounded-lg border p-3 text-xs"></div>

                    <button type="button" id="btn_verify_integrity" class="kt-btn kt-btn-primary w-full justify-center">
                        <i class="ki-filled ki-verify"></i> Verificar Cadena HMAC (últimos 1,000)
                    </button>

                    <div class="border-t border-border pt-3 flex flex-col gap-1.5 text-xs text-secondary-foreground">
                        <div class="flex justify-between">
                            <span>Retención global base:</span>
                            <strong class="text-mono">{{ $health['retention']['global_days'] }} días</strong>
                        </div>
                        <div class="flex justify-between">
                            <span>Respaldo cifrado pendiente:</span>
                            <strong class="{{ $health['fallback']['pending_count'] > 0 ? 'text-amber-600' : 'text-green-600' }}">{{ $health['fallback']['pending_count'] }} archivos</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Fila 3: Distribución por Canal y por Alcance de Política --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Eventos por Canal</h3>
                </div>
                <div class="kt-card-content p-5">
                    @forelse($health['mongo']['by_channel'] as $item)
                        <div class="flex items-center justify-between py-2 border-b border-border last:border-b-0 text-sm">
                            <span class="font-mono text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-700">{{ $item['canal'] }}</span>
                            <span class="font-semibold text-mono">{{ number_format($item['count']) }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-secondary-foreground">Sin eventos registrados aún.</p>
                    @endforelse
                </div>
            </div>

            <div class="kt-card">
                <div class="kt-card-header">
                    <h3 class="kt-card-title text-sm">Cobertura de Políticas por Alcance</h3>
                </div>
                <div class="kt-card-content p-5">
                    @foreach($health['policies']['by_scope'] as $scope => $cnt)
                        <div class="flex items-center justify-between py-2 border-b border-border last:border-b-0 text-sm">
                            <span class="capitalize text-secondary-foreground">{{ $scope }}</span>
                            <span class="font-semibold text-mono">{{ $cnt }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            const verifyBtn = document.getElementById('btn_verify_integrity');
            const resultBox = document.getElementById('integrity_result_box');

            if (verifyBtn) {
                verifyBtn.addEventListener('click', async function () {
                    verifyBtn.disabled = true;
                    verifyBtn.innerHTML = '<i class="ki-filled ki-arrows-circle"></i> Verificando cadena...';

                    try {
                        const res = await fetch('{{ route('admin.auditoria.dashboard.verify_integrity') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ limit: 1000 }),
                        });
                        const data = await res.json();

                        if (!res.ok || !data.ok) {
                            throw new Error(data.message || 'No se pudo verificar la cadena.');
                        }

                        const r = data.report;
                        resultBox.classList.remove('hidden', 'border-green-300', 'bg-green-50', 'text-green-800', 'border-red-300', 'bg-red-50', 'text-red-800');
                        if (r.valid) {
                            resultBox.classList.add('border-green-300', 'bg-green-50', 'text-green-800');
                            resultBox.innerHTML = `<strong>Cadena Íntegra:</strong> ${r.checked} revisados (${r.signed_count} firmados, ${r.unsigned_count} legados). Sin alteraciones.`;
                        } else {
                            resultBox.classList.add('border-red-300', 'bg-red-50', 'text-red-800');
                            resultBox.innerHTML = `<strong>Alerta Forense:</strong> Firmas inválidas: ${r.invalid_hashes.length} | Rupturas de enlace: ${r.broken_links.length}.`;
                        }
                    } catch (err) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire('Error', err.message || 'Error de verificación', 'error');
                        }
                    } finally {
                        verifyBtn.disabled = false;
                        verifyBtn.innerHTML = '<i class="ki-filled ki-verify"></i> Verificar Cadena HMAC (últimos 1,000)';
                    }
                });
            }

            const replayBtn = document.getElementById('btn_replay_fallback');
            if (replayBtn) {
                replayBtn.addEventListener('click', async function () {
                    replayBtn.disabled = true;
                    try {
                        const res = await fetch('{{ route('admin.auditoria.dashboard.replay_fallback') }}', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                            },
                        });
                        const data = await res.json();
                        const s = data.summary || {};
                        if (typeof Swal !== 'undefined') {
                            Swal.fire(
                                data.ok ? 'Respaldo sincronizado' : 'Re-inyección parcial',
                                `Re-inyectados: ${s.replayed ?? 0} | Fallidos: ${s.failed ?? 0} | Restantes: ${s.remaining ?? 0}`,
                                data.ok ? 'success' : 'warning'
                            ).then(() => window.location.reload());
                        }
                    } catch (err) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire('Error', 'No se pudo ejecutar la re-inyección.', 'error');
                        }
                    } finally {
                        replayBtn.disabled = false;
                    }
                });
            }
        })();
    </script>
    @endpush
@endsection
