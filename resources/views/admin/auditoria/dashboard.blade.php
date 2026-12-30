@extends('layouts.backend.base')

@section('content')
    @php
        $series = $health['mongo']['daily_series'] ?? [];
        $chartLabels = array_map(static fn (array $pt): string => substr($pt['date'], 5), $series);
        $chartValues = array_map(static fn (array $pt): int => (int) $pt['count'], $series);
    @endphp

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
                        <i class="ki-filled ki-magnifier text-base"></i> Explorador Forense
                    </a>
                @endcan
                @can('audit.policies.manage')
                    <a href="{{ route('admin.auditoria.politicas.index') }}" class="kt-btn kt-btn-outline">
                        <i class="ki-filled ki-setting-2 text-base"></i> Políticas
                    </a>
                @endcan
                @can('audit.retention.manage')
                    <a href="{{ route('admin.auditoria.retencion.index') }}" class="kt-btn kt-btn-primary">
                        <i class="ki-filled ki-shield-tick text-base"></i> Retención y Legal Hold
                    </a>
                @endcan
            </div>
        </div>
    </div>

    <div class="kt-container-fixed pb-10">
        <div class="grid gap-5 lg:gap-7.5">
            {{-- Alerta crítica si MongoDB falla --}}
            @if(! $health['mongo']['connected'])
                <div class="kt-card border border-border bg-destructive/10">
                    <div class="kt-card-content px-5 py-4 flex items-start gap-3 text-sm text-foreground">
                        <i class="ki-filled ki-shield-cross text-xl text-destructive mt-0.5"></i>
                        <div>
                            <strong>Alerta Crítica de MongoDB:</strong> No se pudo establecer conexión con la colección de auditoría.
                            <span class="block text-xs mt-1 font-mono text-secondary-foreground">{{ $health['mongo']['error'] }}</span>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Alerta si hay respaldos cifrados pendientes --}}
            @if($health['fallback']['pending_count'] > 0)
                <div class="kt-card border border-border bg-warning/10">
                    <div class="kt-card-content px-5 py-4 flex flex-wrap items-center justify-between gap-4 text-sm text-foreground">
                        <div class="flex items-center gap-3">
                            <i class="ki-filled ki-information-2 text-xl text-warning"></i>
                            <span>
                                <strong>Respaldo Cifrado Activo:</strong> Existen
                                <span class="font-bold">{{ $health['fallback']['pending_count'] }}</span>
                                eventos cifrados en disco pendientes de re-inyección hacia MongoDB.
                            </span>
                        </div>
                        <button type="button" id="btn_replay_fallback" class="kt-btn kt-btn-sm kt-btn-primary">
                            <i class="ki-filled ki-arrows-circle text-sm"></i> Re-inyectar ahora
                        </button>
                    </div>
                </div>
            @endif

            {{-- KPIs Principales (4 columnas horizontales con padding uniforme Metronic) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 lg:gap-7.5">
                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Total Eventos (MongoDB)</span>
                            <span class="inline-flex items-center justify-center size-10 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-data text-xl"></i>
                            </span>
                        </div>
                        <div class="text-3xl font-semibold text-mono">{{ number_format($health['mongo']['total']) }}</div>
                        <div class="text-xs text-secondary-foreground">
                            Hoy: <strong class="text-foreground">{{ number_format($health['mongo']['today']) }}</strong> · 24h: <strong class="text-foreground">{{ number_format($health['mongo']['last_24h']) }}</strong>
                        </div>
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Cola Horizon ({{ $health['queue']['queue_name'] }})</span>
                            <span class="inline-flex items-center justify-center size-10 rounded-lg {{ $health['queue']['redis_connected'] ? 'bg-success/10 text-success' : 'bg-destructive/10 text-destructive' }}">
                                <i class="ki-filled ki-abstract-26 text-xl"></i>
                            </span>
                        </div>
                        <div class="text-3xl font-semibold text-mono">{{ number_format($health['queue']['pending_jobs']) }}</div>
                        <div class="text-xs text-secondary-foreground">
                            Redis: <strong class="text-foreground">{{ $health['queue']['redis_connected'] ? 'Conectado' : 'Caído' }}</strong> · Fallidos: <strong class="{{ $health['queue']['failed_jobs'] > 0 ? 'text-destructive' : 'text-foreground' }}">{{ $health['queue']['failed_jobs'] }}</strong>
                        </div>
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Políticas Dinámicas</span>
                            <span class="inline-flex items-center justify-center size-10 rounded-lg bg-info/10 text-info">
                                <i class="ki-filled ki-setting-3 text-xl"></i>
                            </span>
                        </div>
                        <div class="text-3xl font-semibold text-mono">
                            {{ $health['policies']['active'] }} <span class="text-base font-normal text-secondary-foreground">/ {{ $health['policies']['total'] }}</span>
                        </div>
                        <div class="text-xs text-secondary-foreground">
                            Permisos auditables: <strong class="text-foreground">{{ $health['policies']['auditable_permissions'] }}</strong>
                        </div>
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Integridad y Legal Hold</span>
                            <span class="inline-flex items-center justify-center size-10 rounded-lg bg-success/10 text-success">
                                <i class="ki-filled ki-shield-tick text-xl"></i>
                            </span>
                        </div>
                        <div class="text-3xl font-semibold text-mono">{{ number_format($health['mongo']['signed_count']) }}</div>
                        <div class="text-xs text-secondary-foreground">
                            {{ $health['integrity']['algorithm'] }} · Legal Hold: <strong class="text-foreground">{{ number_format($health['mongo']['legal_hold_count']) }}</strong>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Fila 2: Volumen 7 días (Horizontal con ApexCharts + Tarjetas Diarias con Iconos) + Verificación HMAC --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 lg:gap-7.5 items-stretch">
                <div class="kt-card lg:col-span-2">
                    <div class="kt-card-header flex-wrap gap-3 py-4" style="height: auto;">
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex items-center justify-center size-9 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-chart-line-up-2 text-lg"></i>
                            </span>
                            <div class="flex flex-col">
                                <h3 class="kt-card-title text-sm">Volumen de Eventos (Últimos 7 días)</h3>
                                <span class="text-xs text-secondary-foreground">Distribución diaria horizontal en MongoDB</span>
                            </div>
                        </div>
                        <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">
                            <i class="ki-filled ki-calendar-tick text-xs me-1"></i>
                            Total 7d: {{ number_format($health['mongo']['last_7_days']) }}
                        </span>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-5">
                        @if(count($series) > 0)
                            {{-- Gráfica ApexCharts Horizontal --}}
                            <div id="audit_volume_7d_chart" class="w-full" style="min-height: 230px;"></div>

                            {{-- Tira horizontal de indicadores diarios con iconos --}}
                            <div class="flex flex-row flex-wrap items-stretch gap-2.5 pt-2 border-t border-border">
                                @foreach($series as $point)
                                    <div class="flex-1 min-w-[82px] rounded-lg border border-border bg-accent/40 px-3 py-2.5 flex flex-col items-center justify-center gap-1">
                                        <span class="inline-flex items-center justify-center size-7 rounded-md {{ $point['count'] > 0 ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground' }}">
                                            <i class="ki-filled ki-calendar text-sm"></i>
                                        </span>
                                        <span class="text-sm font-semibold text-mono">{{ number_format($point['count']) }}</span>
                                        <span class="text-[11px] font-mono text-secondary-foreground">{{ substr($point['date'], 5) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="flex flex-col items-center justify-center gap-2 py-10 text-secondary-foreground">
                                <i class="ki-filled ki-chart-simple-2 text-3xl text-muted-foreground"></i>
                                <span class="text-sm">Sin datos disponibles en MongoDB.</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-verify text-lg text-success"></i>
                            <h3 class="kt-card-title text-sm">Integridad de Cadena HMAC</h3>
                        </div>
                        <span class="kt-badge kt-badge-sm kt-badge-outline {{ $health['integrity']['enabled'] ? 'kt-badge-success' : 'kt-badge-secondary' }}">
                            {{ $health['integrity']['enabled'] ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col justify-between gap-5">
                        <p class="text-xs text-secondary-foreground leading-relaxed">
                            Verifica criptográficamente la secuencia encadenada <code>prev_hash &rarr; hash</code>
                            ({{ $health['integrity']['algorithm'] }}) para detectar manipulaciones o borrados no autorizados.
                        </p>

                        <div id="integrity_result_box" class="hidden rounded-lg border border-border p-3.5 text-xs leading-relaxed"></div>

                        <button type="button" id="btn_verify_integrity" class="kt-btn kt-btn-primary w-full justify-center">
                            <i class="ki-filled ki-verify text-base"></i> Verificar Cadena HMAC (últimos 1,000)
                        </button>

                        <div class="border-t border-border pt-4 flex flex-col gap-2.5 text-xs text-secondary-foreground">
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <i class="ki-filled ki-calendar-tick text-sm text-muted-foreground"></i>
                                    Retención global base:
                                </span>
                                <strong class="text-mono">{{ $health['retention']['global_days'] }} días</strong>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <i class="ki-filled ki-folder-added text-sm text-muted-foreground"></i>
                                    Respaldo cifrado pendiente:
                                </span>
                                <strong class="{{ $health['fallback']['pending_count'] > 0 ? 'text-warning' : 'text-success' }}">
                                    {{ $health['fallback']['pending_count'] }} archivos
                                </strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Fila 3: Distribución por Canal y por Alcance de Política --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">
                <div class="kt-card">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-route text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Eventos por Canal</h3>
                        </div>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6">
                        @forelse($health['mongo']['by_channel'] as $item)
                            <div class="flex items-center justify-between py-2.5 border-b border-border last:border-b-0 text-sm">
                                <span class="kt-badge kt-badge-sm kt-badge-outline font-mono">{{ $item['canal'] }}</span>
                                <span class="font-semibold text-mono">{{ number_format($item['count']) }}</span>
                            </div>
                        @empty
                            <p class="text-sm text-secondary-foreground py-2">Sin eventos registrados aún.</p>
                        @endforelse
                    </div>
                </div>

                <div class="kt-card">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-category text-base text-primary"></i>
                            <h3 class="kt-card-title text-sm">Cobertura de Políticas por Alcance</h3>
                        </div>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6">
                        @foreach($health['policies']['by_scope'] as $scope => $cnt)
                            <div class="flex items-center justify-between py-2.5 border-b border-border last:border-b-0 text-sm">
                                <span class="capitalize text-secondary-foreground">{{ $scope }}</span>
                                <span class="font-semibold text-mono">{{ $cnt }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            // 1. Gráfica ApexCharts de Volumen de Eventos (Últimos 7 días)
            const chartEl = document.getElementById('audit_volume_7d_chart');
            if (chartEl && typeof ApexCharts !== 'undefined') {
                const labels = @json($chartLabels);
                const values = @json($chartValues);

                const chart = new ApexCharts(chartEl, {
                    series: [{
                        name: 'Eventos auditados',
                        data: values,
                    }],
                    chart: {
                        type: 'bar',
                        height: 230,
                        toolbar: { show: false },
                        fontFamily: 'Inter, sans-serif',
                    },
                    plotOptions: {
                        bar: {
                            borderRadius: 6,
                            columnWidth: '45%',
                            distributed: false,
                        },
                    },
                    dataLabels: {
                        enabled: true,
                        style: {
                            fontSize: '11px',
                            colors: ['#4B5675'],
                        },
                    },
                    xaxis: {
                        categories: labels,
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        labels: {
                            style: {
                                colors: '#99A1B7',
                                fontSize: '12px',
                            },
                        },
                    },
                    yaxis: {
                        min: 0,
                        forceNiceScale: true,
                        labels: {
                            style: {
                                colors: '#99A1B7',
                                fontSize: '12px',
                            },
                            formatter: function (val) {
                                return Math.round(val);
                            },
                        },
                    },
                    grid: {
                        borderColor: 'rgba(153, 161, 183, 0.2)',
                        strokeDashArray: 4,
                    },
                    colors: ['#1B84FF'],
                    tooltip: {
                        y: {
                            formatter: function (val) {
                                return val + ' evento(s)';
                            },
                        },
                    },
                });
                chart.render();
            }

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
                        resultBox.classList.remove('hidden', 'bg-success/10', 'bg-destructive/10', 'text-success', 'text-destructive');
                        if (r.valid) {
                            resultBox.classList.add('bg-success/10', 'text-success');
                            resultBox.innerHTML = `<strong>Cadena Íntegra:</strong> ${r.checked} revisados (${r.signed_count} firmados, ${r.unsigned_count} legados). Sin alteraciones.`;
                        } else {
                            resultBox.classList.add('bg-destructive/10', 'text-destructive');
                            resultBox.innerHTML = `<strong>Alerta Forense:</strong> Firmas inválidas: ${r.invalid_hashes.length} | Rupturas de enlace: ${r.broken_links.length}.`;
                        }
                    } catch (err) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire('Error', err.message || 'Error de verificación', 'error');
                        }
                    } finally {
                        verifyBtn.disabled = false;
                        verifyBtn.innerHTML = '<i class="ki-filled ki-verify text-base"></i> Verificar Cadena HMAC (últimos 1,000)';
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
