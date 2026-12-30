@extends('layouts.backend.base')

@section('content')
    @php
        $status = $snapshot['status'];
        $metrics = $snapshot['metrics'];
        $cfg = $snapshot['config'];
        $channels = $snapshot['channels'];
    @endphp

    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-1.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-xl font-medium leading-none text-mono">
                        Dashboard de WebSockets (Laravel Reverb)
                    </h1>
                    <span id="reverb_header_badge"
                          class="kt-badge kt-badge-sm kt-badge-outline {{ $status['online'] ? 'kt-badge-success' : 'kt-badge-destructive' }}">
                        <span class="size-1.5 rounded-full me-1.5 {{ $status['online'] ? 'bg-success' : 'bg-destructive' }}"></span>
                        <span id="reverb_header_badge_text">{{ $status['online'] ? 'En línea' : 'Fuera de línea' }}</span>
                    </span>
                </div>
                <span class="text-sm text-secondary-foreground">
                    Monitoreo en tiempo real del servidor WebSocket, conexiones activas, canales y prueba End-to-End con Echo
                    · Última lectura: <strong id="reverb_checked_at" class="text-foreground">{{ $snapshot['checked_at'] }}</strong>
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <select id="reverb_poll_interval" class="kt-select w-auto min-w-[145px]" title="Intervalo de actualización automática">
                    <option value="1000" selected>Auto: cada 1s</option>
                    <option value="2000">Auto: cada 2s</option>
                    <option value="5000">Auto: cada 5s</option>
                    <option value="10000">Auto: cada 10s</option>
                    <option value="30000">Auto: cada 30s</option>
                    <option value="0">Auto: pausado</option>
                </select>

                <button type="button" id="btn_reverb_refresh" class="kt-btn kt-btn-outline">
                    <i class="ki-filled ki-arrows-circle text-base"></i> Actualizar
                </button>

                @can('reverb.manage')
                    <button type="button" id="btn_reverb_restart" class="kt-btn kt-btn-destructive kt-btn-outline">
                        <i class="ki-filled ki-arrow-circle-right text-base"></i> Reiniciar Reverb
                    </button>
                @endcan
            </div>
        </div>
    </div>

    <div class="kt-container-fixed pb-10">
        <div class="grid gap-5 lg:gap-7.5">

            {{-- Alerta dinámica si el servidor Reverb no responde o tiene error de API --}}
            <div id="reverb_error_banner"
                 class="kt-card border border-border bg-destructive/10 {{ $status['error'] ? '' : 'hidden' }}">
                <div class="kt-card-content px-5 py-4 flex items-start gap-3 text-sm text-foreground">
                    <i class="ki-filled ki-shield-cross text-xl text-destructive mt-0.5 shrink-0"></i>
                    <div class="min-w-0">
                        <strong>Alerta de Conectividad con Laravel Reverb:</strong>
                        <span id="reverb_error_text" class="block text-xs mt-1 font-mono text-secondary-foreground break-all">
                            {{ $status['error'] ?? '' }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Advertencia si el driver de broadcasting no está configurado en reverb --}}
            @if(! $cfg['driver_is_reverb'])
                <div class="kt-card border border-border bg-warning/10">
                    <div class="kt-card-content px-5 py-4 flex items-start gap-3 text-sm text-foreground">
                        <i class="ki-filled ki-information-2 text-xl text-warning mt-0.5 shrink-0"></i>
                        <div>
                            <strong>Broadcasting no apunta a Reverb:</strong> El valor actual de
                            <code>BROADCAST_CONNECTION</code> es <code>{{ $cfg['broadcast_driver'] }}</code>.
                            Para emitir eventos en tiempo real por WebSockets debe configurarse en <code>reverb</code>.
                        </div>
                    </div>
                </div>
            @endif

            {{-- KPIs Principales (4 columnas horizontales Metronic) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 lg:gap-7.5">
                {{-- KPI 1: Estado del Servidor --}}
                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Servidor Reverb</span>
                            <span id="kpi_status_icon_wrap"
                                  class="inline-flex items-center justify-center size-10 rounded-lg {{ $status['online'] ? 'bg-success/10 text-success' : 'bg-destructive/10 text-destructive' }}">
                                <i class="ki-filled ki-technology-4 text-xl"></i>
                            </span>
                        </div>
                        <div id="kpi_status_value" class="text-3xl font-semibold text-mono">
                            {{ $status['online'] ? 'Online' : 'Offline' }}
                        </div>
                        <div class="text-xs text-secondary-foreground">
                            Latencia HTTP:
                            <strong id="kpi_latency_value" class="text-foreground">
                                {{ $status['latency_ms'] !== null ? $status['latency_ms'].' ms' : 'N/D' }}
                            </strong>
                            · API:
                            <strong id="kpi_api_value" class="text-foreground">
                                {{ $status['api_reachable'] ? 'OK' : 'Sin acceso' }}
                            </strong>
                        </div>
                    </div>
                </div>

                {{-- KPI 2: Conexiones Activas --}}
                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Conexiones Activas</span>
                            <span class="inline-flex items-center justify-center size-10 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-people text-xl"></i>
                            </span>
                        </div>
                        <div id="kpi_connections_value" class="text-3xl font-semibold text-mono">
                            {{ $metrics['connections'] !== null ? number_format($metrics['connections']) : '—' }}
                        </div>
                        <div class="text-xs text-secondary-foreground">
                            Límite configurado:
                            <strong class="text-foreground">
                                {{ $cfg['max_connections'] !== null ? number_format($cfg['max_connections']) : 'Sin límite' }}
                            </strong>
                        </div>
                    </div>
                </div>

                {{-- KPI 3: Canales Activos --}}
                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Canales Activos</span>
                            <span class="inline-flex items-center justify-center size-10 rounded-lg bg-info/10 text-info">
                                <i class="ki-filled ki-abstract-26 text-xl"></i>
                            </span>
                        </div>
                        <div id="kpi_channels_value" class="text-3xl font-semibold text-mono">
                            {{ number_format($metrics['channels_count']) }}
                        </div>
                        <div class="text-xs text-secondary-foreground">
                            Suscripciones totales:
                            <strong id="kpi_subscriptions_value" class="text-foreground">
                                {{ number_format($metrics['total_subscriptions']) }}
                            </strong>
                        </div>
                    </div>
                </div>

                {{-- KPI 4: Cliente Echo (Navegador actual) --}}
                <div class="kt-card">
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col gap-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium uppercase tracking-wide text-secondary-foreground">Cliente Echo (Local)</span>
                            <span id="kpi_echo_icon_wrap"
                                  class="inline-flex items-center justify-center size-10 rounded-lg bg-warning/10 text-warning">
                                <i class="ki-filled ki-wifi-square text-xl"></i>
                            </span>
                        </div>
                        <div id="kpi_echo_state" class="text-3xl font-semibold text-mono">
                            Detectando...
                        </div>
                        <div class="text-xs text-secondary-foreground truncate" title="Socket ID asignado por Reverb">
                            Socket ID: <strong id="kpi_echo_socket_id" class="font-mono text-foreground">—</strong>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Fila 2: Gráfica en Vivo + Diagnóstico End-to-End (Ping) --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 lg:gap-7.5 items-stretch">
                {{-- Gráfica de Conexiones y Latencia en Sesión --}}
                <div class="kt-card lg:col-span-2">
                    <div class="kt-card-header flex-wrap gap-3 py-4" style="height: auto;">
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex items-center justify-center size-9 rounded-lg bg-primary/10 text-primary">
                                <i class="ki-filled ki-chart-line-up-2 text-lg"></i>
                            </span>
                            <div class="flex flex-col">
                                <h3 class="kt-card-title text-sm">Telemetría en Tiempo Real (Sesión Actual)</h3>
                                <span class="text-xs text-secondary-foreground">Evolución de conexiones WebSocket activas y latencia HTTP (/up)</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">
                                Privados: <strong id="badge_type_private" class="ms-1">{{ $metrics['channel_types']['private'] }}</strong>
                            </span>
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info">
                                Presencia: <strong id="badge_type_presence" class="ms-1">{{ $metrics['channel_types']['presence'] }}</strong>
                            </span>
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-secondary">
                                Públicos: <strong id="badge_type_public" class="ms-1">{{ $metrics['channel_types']['public'] }}</strong>
                            </span>
                        </div>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6">
                        <div id="reverb_live_chart" class="w-full" style="min-height: 260px;"></div>
                    </div>
                </div>

                {{-- Diagnóstico End-to-End (Ping en Vivo) --}}
                <div class="kt-card">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-send text-lg text-primary"></i>
                            <h3 class="kt-card-title text-sm">Prueba End-to-End (Ping)</h3>
                        </div>
                        <span id="echo_channel_badge" class="kt-badge kt-badge-sm kt-badge-outline kt-badge-secondary">
                            Sin suscribir
                        </span>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6 flex flex-col justify-between gap-4">
                        <div class="flex flex-col gap-3">
                            <p class="text-xs text-secondary-foreground leading-relaxed">
                                Envía un evento inmediato (<code>ReverbDiagnosticPing</code>) por el canal privado
                                <code>private-admin.reverb</code> y mide el tiempo total hasta recibirlo en este navegador.
                            </p>

                            <div id="ping_result_box" class="hidden rounded-lg border border-border p-3 text-xs leading-relaxed"></div>

                            <div class="rounded-lg border border-border bg-accent/40 p-3">
                                <div class="text-[11px] font-medium uppercase tracking-wide text-secondary-foreground mb-2">
                                    Últimos eventos recibidos
                                </div>
                                <div id="ping_history_list" class="flex flex-col gap-1.5 text-xs text-secondary-foreground">
                                    <span class="italic">Aún no se han recibido pings en esta sesión.</span>
                                </div>
                            </div>
                        </div>

                        @can('reverb.manage')
                            <button type="button" id="btn_reverb_ping" class="kt-btn kt-btn-primary w-full justify-center">
                                <i class="ki-filled ki-flash text-base"></i> Enviar Ping de Prueba
                            </button>
                        @else
                            <div class="text-xs text-secondary-foreground text-center py-2 rounded-lg bg-accent/40 border border-border">
                                Requiere permiso <code>reverb.manage</code> para emitir pings.
                            </div>
                        @endcan
                    </div>
                </div>
            </div>

            {{-- Fila 3: Tabla de Canales Activos + Configuración del Servidor --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 lg:gap-7.5 items-start">
                {{-- Tabla de Canales Activos --}}
                <div class="kt-card lg:col-span-2">
                    <div class="kt-card-header flex-wrap gap-3 py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-element-equal text-lg text-info"></i>
                            <h3 class="kt-card-title text-sm">Canales Activos en Reverb</h3>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="text"
                                   id="reverb_channel_filter"
                                   class="kt-input kt-input-sm w-48 sm:w-56"
                                   placeholder="Filtrar canal...">
                        </div>
                    </div>
                    <div class="kt-card-content p-0" data-adaptive-table="true">
                        <div class="kt-scrollable-x-auto overflow-x-auto">
                            <table class="kt-table kt-table-border w-full text-sm">
                                <thead>
                                    <tr>
                                        <th class="text-start px-5 py-3 text-xs font-medium uppercase tracking-wide text-secondary-foreground" data-adaptive-mobile="principal" data-adaptive-title="Canal">Canal</th>
                                        <th class="text-start px-5 py-3 text-xs font-medium uppercase tracking-wide text-secondary-foreground" data-adaptive-mobile="subtitulo" data-adaptive-title="Tipo">Tipo</th>
                                        <th class="text-end px-5 py-3 text-xs font-medium uppercase tracking-wide text-secondary-foreground" data-adaptive-mobile="detalle" data-adaptive-title="Suscriptores">Suscriptores</th>
                                        <th class="text-end px-5 py-3 text-xs font-medium uppercase tracking-wide text-secondary-foreground" data-adaptive-mobile="acciones" data-adaptive-title="Acción">Acción</th>
                                    </tr>
                                </thead>
                                <tbody id="reverb_channels_tbody">
                                    @forelse($channels as $ch)
                                        <tr class="border-t border-border hover:bg-accent/40 transition-colors">
                                            <td class="px-5 py-3 font-mono text-xs text-foreground">
                                                <button type="button"
                                                        class="text-start hover:text-primary underline-offset-2 hover:underline cursor-pointer"
                                                        data-inspect-channel="{{ $ch['name'] }}">
                                                    {{ $ch['name'] }}
                                                </button>
                                            </td>
                                            <td class="px-5 py-3">
                                                @if($ch['type'] === 'private')
                                                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">Privado</span>
                                                @elseif($ch['type'] === 'presence')
                                                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info">Presencia</span>
                                                @else
                                                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-secondary">Público</span>
                                                @endif
                                            </td>
                                            <td class="px-5 py-3 text-end font-semibold text-mono">{{ number_format($ch['subscription_count']) }}</td>
                                            <td class="px-5 py-3 text-end">
                                                <button type="button"
                                                        class="kt-btn kt-btn-xs kt-btn-outline"
                                                        data-inspect-channel="{{ $ch['name'] }}">
                                                    <i class="ki-filled ki-eye text-xs"></i> En vivo
                                                </button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-5 py-8 text-center text-xs text-secondary-foreground">
                                                No hay canales activos reportados en este momento.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- Parámetros de Configuración y Escalado --}}
                <div class="kt-card">
                    <div class="kt-card-header py-4" style="height: auto;">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-setting-2 text-lg text-primary"></i>
                            <h3 class="kt-card-title text-sm">Configuración Activa</h3>
                        </div>
                        <span class="kt-badge kt-badge-sm kt-badge-outline {{ $cfg['scaling_enabled'] ? 'kt-badge-success' : 'kt-badge-secondary' }}">
                            {{ $cfg['scaling_enabled'] ? 'Scaling Redis' : 'Instancia Única' }}
                        </span>
                    </div>
                    <div class="kt-card-content p-5 lg:p-6">
                        @php
                            $configRows = [
                                ['label' => 'Driver Broadcasting', 'value' => $cfg['broadcast_driver']],
                                ['label' => 'Endpoint API', 'value' => $status['endpoint']],
                                ['label' => 'Bind Interno', 'value' => $cfg['server_host'].':'.$cfg['server_port']],
                                ['label' => 'TLS / Esquema', 'value' => strtoupper($cfg['scheme']).($cfg['use_tls'] ? ' (TLS)' : ' (Sin TLS)')],
                                ['label' => 'App ID', 'value' => $cfg['app_id'] !== '' ? $cfg['app_id'] : 'No configurado'],
                                ['label' => 'App Key', 'value' => $cfg['app_key_masked']],
                                ['label' => 'Ping Interval', 'value' => $cfg['ping_interval'].' s'],
                                ['label' => 'Activity Timeout', 'value' => $cfg['activity_timeout'].' s'],
                                ['label' => 'Tamaño Máx. Mensaje', 'value' => number_format($cfg['max_message_size']).' bytes'],
                                ['label' => 'Escalado Horizontal', 'value' => $cfg['scaling_enabled'] ? strtoupper($cfg['scaling_driver']).' ('.$cfg['scaling_channel'].')' : 'Deshabilitado'],
                            ];
                        @endphp

                        @foreach($configRows as $row)
                            <div class="flex items-center justify-between gap-3 py-2.5 border-b border-border last:border-b-0 text-xs">
                                <span class="text-secondary-foreground">{{ $row['label'] }}</span>
                                <span class="font-mono font-medium text-foreground text-end break-all">{{ $row['value'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

        </div>
    </div>

    {{-- Modal: Inspector de Canal en Tiempo Real --}}
    <style>
        .reverb-events-viewport {
            height: 280px;
            min-height: 280px;
            max-height: 280px;
            overflow-y: auto;
            overflow-x: hidden;
            box-sizing: border-box;
        }
        .reverb-code-box {
            display: block;
            width: 100%;
            max-width: 100%;
            margin: 0;
            padding: 0.625rem;
            border-radius: 0.375rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11px;
            line-height: 1.5;
            overflow-x: auto;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
            box-sizing: border-box;
        }
        .reverb-code-box.code-nowrap {
            white-space: pre;
            overflow-wrap: normal;
            word-break: normal;
        }
    </style>

    <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_reverb_channel">
        <div class="kt-modal-content max-w-[600px] w-full" style="max-width: 600px !important;">
            <div class="kt-modal-header flex items-center justify-between gap-3 py-4 px-5">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span class="inline-flex items-center justify-center size-8 rounded-lg bg-primary/10 text-primary shrink-0">
                        <i class="ki-filled ki-element-equal text-base"></i>
                    </span>
                    <div class="flex flex-col min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 id="modal_ch_name" class="kt-modal-title text-sm font-mono truncate">—</h3>
                            <span id="modal_ch_type_badge" class="kt-badge kt-badge-sm kt-badge-outline kt-badge-secondary">—</span>
                            <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-success">
                                <span class="size-1.5 rounded-full bg-success me-1.5 animate-pulse"></span>
                                En vivo (2.5s)
                            </span>
                        </div>
                        <span class="text-xs text-secondary-foreground">
                            Inspección en tiempo real del canal · Actualizado: <strong id="modal_ch_checked_at" class="text-foreground">—</strong>
                        </span>
                    </div>
                </div>
                <button type="button" class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline shrink-0" data-kt-modal-dismiss="true" aria-label="Cerrar">
                    <i class="ki-filled ki-cross text-sm"></i>
                </button>
            </div>

            <div class="kt-modal-body p-5 flex flex-col gap-4 max-h-[75vh] overflow-y-auto">
                {{-- Alerta de error de API del canal --}}
                <div id="modal_ch_error" class="hidden rounded-lg border border-border bg-destructive/10 px-4 py-3 text-xs text-destructive"></div>

                {{-- 3 Mini-KPIs del canal --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="rounded-lg border border-border bg-accent/40 p-3.5 flex flex-col gap-1">
                        <span class="text-[11px] font-medium uppercase tracking-wide text-secondary-foreground">Estado del Canal</span>
                        <div id="modal_ch_occupied" class="text-lg font-semibold text-mono">—</div>
                    </div>
                    <div class="rounded-lg border border-border bg-accent/40 p-3.5 flex flex-col gap-1">
                        <span class="text-[11px] font-medium uppercase tracking-wide text-secondary-foreground">Suscriptores Activos</span>
                        <div id="modal_ch_subs" class="text-lg font-semibold text-mono">—</div>
                    </div>
                    <div class="rounded-lg border border-border bg-accent/40 p-3.5 flex flex-col gap-1">
                        <span class="text-[11px] font-medium uppercase tracking-wide text-secondary-foreground">Stream WebSocket</span>
                        <div id="modal_ch_stream_state" class="text-sm font-semibold text-mono">Conectando...</div>
                    </div>
                </div>

                {{-- Propietario (cuando el canal es private-user.{id}) --}}
                <div id="modal_ch_owner_box" class="hidden rounded-lg border border-border p-3.5 flex flex-wrap items-center justify-between gap-3 bg-primary/5">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex items-center justify-center size-9 rounded-lg bg-primary/10 text-primary">
                            <i class="ki-filled ki-profile-circle text-lg"></i>
                        </span>
                        <div class="flex flex-col">
                            <span class="text-xs font-semibold text-foreground" id="modal_ch_owner_name">—</span>
                            <span class="text-[11px] text-secondary-foreground" id="modal_ch_owner_meta">—</span>
                        </div>
                    </div>
                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">Canal Personal</span>
                </div>

                {{-- Usuarios conectados (cuando el canal es presence-*) --}}
                <div id="modal_ch_presence_box" class="hidden rounded-lg border border-border p-3.5 flex flex-col gap-2">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-foreground">Usuarios en Presencia</span>
                        <span id="modal_ch_user_count" class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info">0</span>
                    </div>
                    <div id="modal_ch_presence_list" class="flex flex-wrap gap-2 text-xs"></div>
                </div>

                {{-- Consola de Eventos en Tiempo Real --}}
                <div class="rounded-lg border border-border flex flex-col overflow-hidden">
                    <div class="px-4 py-2.5 bg-accent/40 border-b border-border flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <i class="ki-filled ki-code text-sm text-primary"></i>
                            <span class="text-xs font-semibold text-foreground">Eventos en Tiempo Real</span>
                            <span id="modal_ch_event_count" class="kt-badge kt-badge-xs kt-badge-outline kt-badge-primary">0</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @can('reverb.manage')
                                <button type="button" id="btn_modal_send_ping" class="hidden kt-btn kt-btn-xs kt-btn-primary">
                                    <i class="ki-filled ki-flash text-xs"></i> Enviar Ping aquí
                                </button>
                            @endcan
                            <button type="button" id="btn_modal_toggle_wrap" class="kt-btn kt-btn-xs kt-btn-outline">
                                Scroll horizontal
                            </button>
                            <button type="button" id="btn_modal_toggle_pause" class="kt-btn kt-btn-xs kt-btn-outline">
                                <i class="ki-filled ki-time text-xs"></i> Pausar
                            </button>
                            <button type="button" id="btn_modal_clear_events" class="kt-btn kt-btn-xs kt-btn-outline">
                                <i class="ki-filled ki-trash text-xs"></i> Limpiar
                            </button>
                        </div>
                    </div>

                    <div id="modal_ch_events_list" class="reverb-events-viewport p-3.5 flex flex-col gap-2.5 bg-background text-xs">
                        <div class="h-full flex items-center justify-center text-secondary-foreground italic">
                            Esperando eventos en tiempo real en este canal...
                        </div>
                    </div>
                </div>
            </div>

            <div class="kt-modal-footer flex items-center justify-between gap-3 py-3.5 px-5">
                <span class="text-[11px] text-secondary-foreground">
                    Los canales privados de otros usuarios muestran métricas en vivo pero mantienen sus payloads aislados por seguridad.
                </span>
                <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-kt-modal-dismiss="true">
                    Cerrar
                </button>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const metricsUrl = '{{ route('admin.reverb.metrics') }}';
            const channelDetailUrl = '{{ route('admin.reverb.channel') }}';
            const pingUrl = '{{ route('admin.reverb.ping') }}';
            const restartUrl = '{{ route('admin.reverb.restart') }}';

            const initialSnapshot = @json($snapshot);
            let latestChannels = initialSnapshot.channels || [];
            let pollTimer = null;

            const MAX_POINTS = 30;
            let metricsInFlight = false;
            const timeLabels = [formatShortTime(new Date())];
            const connSeries = [initialSnapshot.metrics?.connections ?? 0];
            const latencySeries = [initialSnapshot.status?.latency_ms ?? 0];

            function formatShortTime(date) {
                return date.toLocaleTimeString('es-MX', { hour12: false });
            }

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // 1. Gráfica ApexCharts en Tiempo Real
            let liveChart = null;
            const chartEl = document.getElementById('reverb_live_chart');
            if (chartEl && typeof ApexCharts !== 'undefined') {
                liveChart = new ApexCharts(chartEl, {
                    series: [
                        { name: 'Conexiones activas', data: connSeries },
                        { name: 'Latencia HTTP (ms)', data: latencySeries },
                    ],
                    chart: {
                        type: 'area',
                        height: 260,
                        toolbar: { show: false },
                        animations: { enabled: true, easing: 'linear', dynamicAnimation: { speed: 250 } },
                        fontFamily: 'Inter, sans-serif',
                    },
                    stroke: { curve: 'smooth', width: 2 },
                    fill: {
                        type: 'gradient',
                        gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.05, stops: [0, 95, 100] },
                    },
                    dataLabels: { enabled: false },
                    colors: ['#1B84FF', '#17C653'],
                    xaxis: {
                        categories: timeLabels,
                        axisBorder: { show: false },
                        axisTicks: { show: false },
                        labels: { style: { colors: '#99A1B7', fontSize: '11px' } },
                    },
                    yaxis: [
                        {
                            min: 0,
                            forceNiceScale: true,
                            title: { text: 'Conexiones', style: { color: '#99A1B7', fontSize: '11px' } },
                            labels: {
                                style: { colors: '#99A1B7', fontSize: '11px' },
                                formatter: (val) => Math.round(val),
                            },
                        },
                        {
                            opposite: true,
                            min: 0,
                            forceNiceScale: true,
                            title: { text: 'Latencia (ms)', style: { color: '#99A1B7', fontSize: '11px' } },
                            labels: {
                                style: { colors: '#99A1B7', fontSize: '11px' },
                                formatter: (val) => Math.round(val) + ' ms',
                            },
                        },
                    ],
                    grid: {
                        borderColor: 'rgba(153, 161, 183, 0.2)',
                        strokeDashArray: 4,
                    },
                    legend: {
                        position: 'top',
                        horizontalAlign: 'right',
                        labels: { colors: '#99A1B7' },
                    },
                });
                liveChart.render();
            }

            // 2. Renderizado de Tabla de Canales con filtro
            const filterInput = document.getElementById('reverb_channel_filter');
            const channelsTbody = document.getElementById('reverb_channels_tbody');

            function renderChannelsTable() {
                if (!channelsTbody) return;
                const q = (filterInput?.value || '').trim().toLowerCase();
                const filtered = q === ''
                    ? latestChannels
                    : latestChannels.filter((c) => c.name.toLowerCase().includes(q) || c.type.toLowerCase().includes(q));

                if (!filtered.length) {
                    channelsTbody.innerHTML = `
                        <tr>
                            <td colspan="4" class="px-5 py-8 text-center text-xs text-secondary-foreground">
                                ${q === '' ? 'No hay canales activos reportados en este momento.' : 'Ningún canal coincide con el filtro.'}
                            </td>
                        </tr>`;
                    return;
                }

                channelsTbody.innerHTML = filtered.map((ch) => {
                    let badge = '<span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-secondary">Público</span>';
                    if (ch.type === 'private') {
                        badge = '<span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-primary">Privado</span>';
                    } else if (ch.type === 'presence') {
                        badge = '<span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info">Presencia</span>';
                    }

                    const safeName = escapeHtml(ch.name);

                    return `
                        <tr class="border-t border-border hover:bg-accent/40 transition-colors">
                            <td class="px-5 py-3 font-mono text-xs text-foreground">
                                <button type="button"
                                        class="text-start hover:text-primary underline-offset-2 hover:underline cursor-pointer"
                                        data-inspect-channel="${safeName}">
                                    ${safeName}
                                </button>
                            </td>
                            <td class="px-5 py-3">${badge}</td>
                            <td class="px-5 py-3 text-end font-semibold text-mono">${Number(ch.subscription_count || 0).toLocaleString()}</td>
                            <td class="px-5 py-3 text-end">
                                <button type="button"
                                        class="kt-btn kt-btn-xs kt-btn-outline"
                                        data-inspect-channel="${safeName}">
                                    <i class="ki-filled ki-eye text-xs"></i> En vivo
                                </button>
                            </td>
                        </tr>`;
                }).join('');
            }

            if (filterInput) {
                filterInput.addEventListener('input', renderChannelsTable);
            }

            // 3. Actualización del DOM con snapshot nuevo
            function applySnapshot(snap) {
                const st = snap.status || {};
                const mt = snap.metrics || {};
                const online = Boolean(st.online);

                const checkedEl = document.getElementById('reverb_checked_at');
                if (checkedEl) checkedEl.textContent = snap.checked_at || '';

                const headerBadge = document.getElementById('reverb_header_badge');
                const headerBadgeText = document.getElementById('reverb_header_badge_text');
                if (headerBadge && headerBadgeText) {
                    headerBadge.classList.remove('kt-badge-success', 'kt-badge-destructive');
                    headerBadge.classList.add(online ? 'kt-badge-success' : 'kt-badge-destructive');
                    const dot = headerBadge.querySelector('span.rounded-full');
                    if (dot) {
                        dot.classList.remove('bg-success', 'bg-destructive');
                        dot.classList.add(online ? 'bg-success' : 'bg-destructive');
                    }
                    headerBadgeText.textContent = online ? 'En línea' : 'Fuera de línea';
                }

                const errBanner = document.getElementById('reverb_error_banner');
                const errText = document.getElementById('reverb_error_text');
                if (errBanner && errText) {
                    if (st.error) {
                        errText.textContent = st.error;
                        errBanner.classList.remove('hidden');
                    } else {
                        errBanner.classList.add('hidden');
                    }
                }

                const statusWrap = document.getElementById('kpi_status_icon_wrap');
                if (statusWrap) {
                    statusWrap.classList.remove('bg-success/10', 'text-success', 'bg-destructive/10', 'text-destructive');
                    statusWrap.classList.add(online ? 'bg-success/10' : 'bg-destructive/10', online ? 'text-success' : 'text-destructive');
                }

                const setText = (id, text) => {
                    const el = document.getElementById(id);
                    if (el) el.textContent = text;
                };

                setText('kpi_status_value', online ? 'Online' : 'Offline');
                setText('kpi_latency_value', st.latency_ms !== null && st.latency_ms !== undefined ? `${st.latency_ms} ms` : 'N/D');
                setText('kpi_api_value', st.api_reachable ? 'OK' : 'Sin acceso');
                setText('kpi_connections_value', mt.connections !== null && mt.connections !== undefined ? Number(mt.connections).toLocaleString() : '—');
                setText('kpi_channels_value', Number(mt.channels_count || 0).toLocaleString());
                setText('kpi_subscriptions_value', Number(mt.total_subscriptions || 0).toLocaleString());
                setText('badge_type_private', String(mt.channel_types?.private ?? 0));
                setText('badge_type_presence', String(mt.channel_types?.presence ?? 0));
                setText('badge_type_public', String(mt.channel_types?.public ?? 0));

                latestChannels = snap.channels || [];
                renderChannelsTable();

                // Actualizar gráfica
                timeLabels.push(formatShortTime(new Date()));
                connSeries.push(mt.connections ?? 0);
                latencySeries.push(st.latency_ms ?? 0);
                if (timeLabels.length > MAX_POINTS) {
                    timeLabels.shift();
                    connSeries.shift();
                    latencySeries.shift();
                }

                if (liveChart) {
                    liveChart.updateOptions({ xaxis: { categories: timeLabels } }, false, false);
                    liveChart.updateSeries([
                        { name: 'Conexiones activas', data: connSeries },
                        { name: 'Latencia HTTP (ms)', data: latencySeries },
                    ], true);
                }
            }

            async function fetchMetrics() {
                if (metricsInFlight) return;
                metricsInFlight = true;
                try {
                    const res = await fetch(metricsUrl, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (data.ok && data.snapshot) {
                        applySnapshot(data.snapshot);
                    }
                } catch (e) {
                    console.warn('[Reverb Dashboard] Error al consultar métricas:', e);
                } finally {
                    metricsInFlight = false;
                }
            }

            function schedulePolling() {
                if (pollTimer) {
                    clearInterval(pollTimer);
                    pollTimer = null;
                }
                const selectEl = document.getElementById('reverb_poll_interval');
                const ms = parseInt(selectEl?.value || '1000', 10);
                if (ms > 0) {
                    pollTimer = setInterval(fetchMetrics, Math.max(1000, ms));
                }
            }

            document.getElementById('reverb_poll_interval')?.addEventListener('change', schedulePolling);
            document.getElementById('btn_reverb_refresh')?.addEventListener('click', async function () {
                this.disabled = true;
                await fetchMetrics();
                this.disabled = false;
            });

            schedulePolling();

            // 4. Monitoreo de estado local de window.Echo y canal privado admin.reverb
            const pendingPings = new Map();
            const pingHistory = [];

            function updateEchoStatusUI(state, socketId) {
                const stateEl = document.getElementById('kpi_echo_state');
                const socketEl = document.getElementById('kpi_echo_socket_id');
                const iconWrap = document.getElementById('kpi_echo_icon_wrap');

                const labels = {
                    connected: 'Conectado',
                    connecting: 'Conectando...',
                    initialized: 'Inicializado',
                    unavailable: 'No disponible',
                    failed: 'Fallido',
                    disconnected: 'Desconectado',
                };

                if (stateEl) stateEl.textContent = labels[state] || state || 'Desconocido';
                if (socketEl) socketEl.textContent = socketId || '—';

                if (iconWrap) {
                    iconWrap.classList.remove(
                        'bg-success/10', 'text-success',
                        'bg-warning/10', 'text-warning',
                        'bg-destructive/10', 'text-destructive'
                    );
                    if (state === 'connected') {
                        iconWrap.classList.add('bg-success/10', 'text-success');
                    } else if (state === 'unavailable' || state === 'failed' || state === 'disconnected') {
                        iconWrap.classList.add('bg-destructive/10', 'text-destructive');
                    } else {
                        iconWrap.classList.add('bg-warning/10', 'text-warning');
                    }
                }
            }

            function renderPingHistory() {
                const listEl = document.getElementById('ping_history_list');
                if (!listEl) return;
                if (!pingHistory.length) {
                    listEl.innerHTML = '<span class="italic">Aún no se han recibido pings en esta sesión.</span>';
                    return;
                }

                listEl.innerHTML = pingHistory.slice(0, 5).map((item) => `
                    <div class="flex items-center justify-between gap-2 py-1 border-b border-border/60 last:border-b-0">
                        <span class="truncate text-foreground">
                            <i class="ki-filled ki-check-circle text-success me-1"></i>
                            ${escapeHtml(item.triggeredBy)}
                        </span>
                        <span class="font-mono text-[11px] text-secondary-foreground shrink-0">
                            ${item.rttMs !== null ? item.rttMs + ' ms · ' : ''}${escapeHtml(item.receivedAt)}
                        </span>
                    </div>
                `).join('');
            }

            function initEchoMonitor(attempt = 0) {
                if (!window.Echo || !window.Echo.connector || !window.Echo.connector.pusher) {
                    if (attempt < 15) {
                        setTimeout(() => initEchoMonitor(attempt + 1), 400);
                    } else {
                        updateEchoStatusUI('unavailable', null);
                    }
                    return;
                }

                const pusher = window.Echo.connector.pusher;
                const conn = pusher.connection;

                updateEchoStatusUI(conn.state, conn.socket_id);

                conn.bind('state_change', function (states) {
                    updateEchoStatusUI(states.current, conn.socket_id);
                });

                conn.bind('connected', function () {
                    updateEchoStatusUI('connected', conn.socket_id);
                });

                const channelBadge = document.getElementById('echo_channel_badge');
                const channel = window.Echo.private('admin.reverb');

                channel.subscribed(function () {
                    if (channelBadge) {
                        channelBadge.classList.remove('kt-badge-secondary', 'kt-badge-destructive');
                        channelBadge.classList.add('kt-badge-success');
                        channelBadge.textContent = 'Suscrito';
                    }
                });

                channel.error(function () {
                    if (channelBadge) {
                        channelBadge.classList.remove('kt-badge-secondary', 'kt-badge-success');
                        channelBadge.classList.add('kt-badge-destructive');
                        channelBadge.textContent = 'Error Auth';
                    }
                });

                channel.listen('.reverb.ping', function (payload) {
                    const receivedAtPerf = performance.now();
                    let rttMs = null;

                    if (payload.ping_id && pendingPings.has(payload.ping_id)) {
                        const sentPerf = pendingPings.get(payload.ping_id);
                        rttMs = Math.max(1, Math.round(receivedAtPerf - sentPerf));
                        pendingPings.delete(payload.ping_id);
                    }

                    const resultBox = document.getElementById('ping_result_box');
                    if (resultBox) {
                        resultBox.classList.remove('hidden', 'bg-destructive/10', 'text-destructive', 'bg-warning/10', 'text-warning');
                        resultBox.classList.add('bg-success/10', 'text-success');
                        resultBox.innerHTML = `<strong>Ping recibido por WebSocket:</strong> ${rttMs !== null ? `Round-trip total <code>${rttMs} ms</code>` : 'Recibido en tiempo real'} · Hora servidor: <code>${escapeHtml(payload.server_time || '')}</code>.`;
                    }

                    pingHistory.unshift({
                        triggeredBy: payload.triggered_by || 'Sistema',
                        rttMs: rttMs,
                        receivedAt: formatShortTime(new Date()),
                    });
                    renderPingHistory();
                });
            }

            initEchoMonitor();

            // 5. Botón Enviar Ping de Prueba
            const pingBtn = document.getElementById('btn_reverb_ping');
            if (pingBtn) {
                pingBtn.addEventListener('click', async function () {
                    const resultBox = document.getElementById('ping_result_box');
                    pingBtn.disabled = true;
                    pingBtn.innerHTML = '<i class="ki-filled ki-arrows-circle text-base"></i> Enviando ping...';

                    const startedPerf = performance.now();
                    try {
                        const res = await fetch(pingUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                            },
                        });
                        const data = await res.json();

                        if (!res.ok || !data.ok) {
                            throw new Error(data.message || 'No se pudo emitir el ping.');
                        }

                        if (data.ping_id) {
                            pendingPings.set(data.ping_id, startedPerf);
                        }

                        if (resultBox) {
                            resultBox.classList.remove('hidden', 'bg-destructive/10', 'text-destructive', 'bg-success/10', 'text-success');
                            resultBox.classList.add('bg-warning/10', 'text-warning');
                            resultBox.innerHTML = `<strong>Ping despachado</strong> (backend → Reverb: <code>${data.dispatch_ms ?? 0} ms</code>). Esperando recepción en el socket del navegador...`;
                        }
                    } catch (err) {
                        if (resultBox) {
                            resultBox.classList.remove('hidden', 'bg-success/10', 'text-success', 'bg-warning/10', 'text-warning');
                            resultBox.classList.add('bg-destructive/10', 'text-destructive');
                            resultBox.innerHTML = `<strong>Error al enviar ping:</strong> ${escapeHtml(err.message || 'Error inesperado')}`;
                        }
                    } finally {
                        pingBtn.disabled = false;
                        pingBtn.innerHTML = '<i class="ki-filled ki-flash text-base"></i> Enviar Ping de Prueba';
                    }
                });
            }

            // 6. Botón Reiniciar Reverb
            const restartBtn = document.getElementById('btn_reverb_restart');
            if (restartBtn) {
                restartBtn.addEventListener('click', async function () {
                    let confirmed = true;
                    if (typeof Swal !== 'undefined') {
                        const ans = await Swal.fire({
                            title: '¿Reiniciar Laravel Reverb?',
                            text: 'Se emitirá la señal reverb:restart. Las conexiones WebSocket activas se reconectarán automáticamente.',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'Sí, reiniciar',
                            cancelButtonText: 'Cancelar',
                        });
                        confirmed = ans.isConfirmed;
                    }
                    if (!confirmed) return;

                    restartBtn.disabled = true;
                    try {
                        const res = await fetch(restartUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                            },
                        });
                        const data = await res.json();
                        if (typeof Swal !== 'undefined') {
                            Swal.fire(
                                data.ok ? 'Señal enviada' : 'No se pudo reiniciar',
                                data.message || '',
                                data.ok ? 'success' : 'error'
                            );
                        }
                        setTimeout(fetchMetrics, 1500);
                    } catch (err) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error');
                        }
                    } finally {
                        restartBtn.disabled = false;
                    }
                });
            }

            // 7. Modal de Inspección de Canal en Tiempo Real
            const modalEl = document.getElementById('modal_reverb_channel');
            let activeChannelName = null;
            let modalPollTimer = null;
            let modalPaused = false;
            let modalNoWrap = false;
            let modalEvents = [];
            let modalPusherChannel = null;
            let modalGlobalHandler = null;
            let modalSubOkHandler = null;
            let modalSubErrHandler = null;
            let modalSubscribedTemp = false;

            function setModalStreamState(text, tone) {
                const el = document.getElementById('modal_ch_stream_state');
                if (!el) return;
                el.classList.remove('text-success', 'text-warning', 'text-destructive', 'text-secondary-foreground', 'text-mono');
                if (tone === 'success') el.classList.add('text-success');
                else if (tone === 'warning') el.classList.add('text-warning');
                else if (tone === 'destructive') el.classList.add('text-destructive');
                else el.classList.add('text-mono');
                el.textContent = text;
            }

            function renderModalEvents() {
                const listEl = document.getElementById('modal_ch_events_list');
                const countEl = document.getElementById('modal_ch_event_count');
                if (countEl) countEl.textContent = String(modalEvents.length);
                if (!listEl) return;

                if (!modalEvents.length) {
                    listEl.innerHTML = `
                        <div class="h-full flex items-center justify-center text-secondary-foreground italic">
                            Esperando eventos en tiempo real en este canal...
                        </div>`;
                    return;
                }

                const wrapClass = modalNoWrap ? 'reverb-code-box code-nowrap' : 'reverb-code-box';

                listEl.innerHTML = modalEvents.map((ev) => {
                    let pretty = '';
                    try {
                        pretty = typeof ev.payload === 'string'
                            ? ev.payload
                            : JSON.stringify(ev.payload, null, 2);
                    } catch {
                        pretty = String(ev.payload ?? '');
                    }

                    return `
                        <div class="rounded-lg border border-border bg-accent/30 p-3 flex flex-col gap-1.5 shrink-0" style="min-width: 0;">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="kt-badge kt-badge-xs kt-badge-outline kt-badge-primary font-mono">${escapeHtml(ev.name)}</span>
                                <span class="font-mono text-[11px] text-secondary-foreground">${escapeHtml(ev.time)}</span>
                            </div>
                            <pre class="${wrapClass} bg-background border border-border/70 text-foreground">${escapeHtml(pretty)}</pre>
                        </div>`;
                }).join('');
            }

            function detachModalStream() {
                if (modalPusherChannel) {
                    if (modalGlobalHandler && typeof modalPusherChannel.unbind_global === 'function') {
                        modalPusherChannel.unbind_global(modalGlobalHandler);
                    }
                    if (modalSubOkHandler) {
                        modalPusherChannel.unbind('pusher:subscription_succeeded', modalSubOkHandler);
                    }
                    if (modalSubErrHandler) {
                        modalPusherChannel.unbind('pusher:subscription_error', modalSubErrHandler);
                    }
                    if (modalSubscribedTemp && window.Echo?.connector?.pusher && activeChannelName) {
                        window.Echo.connector.pusher.unsubscribe(activeChannelName);
                    }
                }
                modalPusherChannel = null;
                modalGlobalHandler = null;
                modalSubOkHandler = null;
                modalSubErrHandler = null;
                modalSubscribedTemp = false;
            }

            function attachModalStream(channelName) {
                detachModalStream();

                const pusher = window.Echo?.connector?.pusher;
                if (!pusher) {
                    setModalStreamState('Echo no disponible', 'destructive');
                    return;
                }

                const existing = pusher.channel(channelName);
                modalSubscribedTemp = !existing;
                modalPusherChannel = existing || pusher.subscribe(channelName);

                if (modalPusherChannel.subscribed) {
                    setModalStreamState('Escuchando en vivo', 'success');
                } else {
                    setModalStreamState('Suscribiendo...', 'warning');
                }

                modalSubOkHandler = function () {
                    setModalStreamState('Escuchando en vivo', 'success');
                };

                modalSubErrHandler = function () {
                    setModalStreamState('Solo métricas (privado)', 'warning');
                };

                modalGlobalHandler = function (eventName, data) {
                    if (modalPaused) return;
                    if (typeof eventName === 'string' && eventName.startsWith('pusher:')) {
                        return;
                    }
                    modalEvents.unshift({
                        name: eventName,
                        payload: data,
                        time: formatShortTime(new Date()),
                    });
                    if (modalEvents.length > 50) {
                        modalEvents.pop();
                    }
                    renderModalEvents();
                };

                modalPusherChannel.bind('pusher:subscription_succeeded', modalSubOkHandler);
                modalPusherChannel.bind('pusher:subscription_error', modalSubErrHandler);
                modalPusherChannel.bind_global(modalGlobalHandler);
            }

            async function pollChannelDetails() {
                if (!activeChannelName) return;

                try {
                    const url = `${channelDetailUrl}?channel=${encodeURIComponent(activeChannelName)}`;
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (!data.ok || !data.channel) return;

                    const ch = data.channel;

                    const setText = (id, text) => {
                        const el = document.getElementById(id);
                        if (el) el.textContent = text;
                    };

                    setText('modal_ch_checked_at', ch.checked_at || formatShortTime(new Date()));
                    setText('modal_ch_occupied', ch.occupied ? 'Ocupado' : 'Sin suscriptores');
                    setText('modal_ch_subs', Number(ch.subscription_count || 0).toLocaleString());

                    const errBox = document.getElementById('modal_ch_error');
                    if (errBox) {
                        if (ch.error) {
                            errBox.textContent = ch.error;
                            errBox.classList.remove('hidden');
                        } else {
                            errBox.classList.add('hidden');
                        }
                    }

                    const typeBadge = document.getElementById('modal_ch_type_badge');
                    if (typeBadge) {
                        typeBadge.classList.remove('kt-badge-primary', 'kt-badge-info', 'kt-badge-secondary');
                        if (ch.type === 'private') {
                            typeBadge.classList.add('kt-badge-primary');
                            typeBadge.textContent = 'Privado';
                        } else if (ch.type === 'presence') {
                            typeBadge.classList.add('kt-badge-info');
                            typeBadge.textContent = 'Presencia';
                        } else {
                            typeBadge.classList.add('kt-badge-secondary');
                            typeBadge.textContent = 'Público';
                        }
                    }

                    const ownerBox = document.getElementById('modal_ch_owner_box');
                    if (ownerBox) {
                        if (ch.owner) {
                            setText('modal_ch_owner_name', ch.owner.nombre);
                            setText('modal_ch_owner_meta', `@${ch.owner.usuario} · ${ch.owner.correo} · ID #${ch.owner.id}`);
                            ownerBox.classList.remove('hidden');
                        } else {
                            ownerBox.classList.add('hidden');
                        }
                    }

                    const presenceBox = document.getElementById('modal_ch_presence_box');
                    const presenceList = document.getElementById('modal_ch_presence_list');
                    if (presenceBox && presenceList) {
                        if (ch.type === 'presence') {
                            setText('modal_ch_user_count', String(ch.user_count ?? (ch.users?.length || 0)));
                            if (ch.users && ch.users.length) {
                                presenceList.innerHTML = ch.users.map((u) => `
                                    <span class="kt-badge kt-badge-sm kt-badge-outline kt-badge-info">
                                        ${escapeHtml(u.nombre || u.usuario || ('ID ' + u.id))}
                                    </span>`).join('');
                            } else {
                                presenceList.innerHTML = '<span class="text-secondary-foreground italic">Sin usuarios reportados.</span>';
                            }
                            presenceBox.classList.remove('hidden');
                        } else {
                            presenceBox.classList.add('hidden');
                        }
                    }
                } catch (e) {
                    console.warn('[Reverb Modal] Error al consultar detalle de canal:', e);
                }
            }

            function stopChannelInspector() {
                if (modalPollTimer) {
                    clearInterval(modalPollTimer);
                    modalPollTimer = null;
                }
                detachModalStream();
                activeChannelName = null;
            }

            function openChannelInspector(channelName) {
                stopChannelInspector();

                activeChannelName = channelName;
                modalPaused = false;
                modalEvents = [];

                const pauseBtn = document.getElementById('btn_modal_toggle_pause');
                if (pauseBtn) {
                    pauseBtn.innerHTML = '<i class="ki-filled ki-time text-xs"></i> Pausar';
                }

                const nameEl = document.getElementById('modal_ch_name');
                if (nameEl) nameEl.textContent = channelName;

                const sendPingBtn = document.getElementById('btn_modal_send_ping');
                if (sendPingBtn) {
                    if (channelName === 'private-admin.reverb') {
                        sendPingBtn.classList.remove('hidden');
                    } else {
                        sendPingBtn.classList.add('hidden');
                    }
                }

                renderModalEvents();
                attachModalStream(channelName);
                pollChannelDetails();
                modalPollTimer = setInterval(pollChannelDetails, 2500);

                if (modalEl && typeof KTModal !== 'undefined') {
                    const instance = KTModal.getInstance(modalEl);
                    if (instance) {
                        instance.show();
                    }
                }
            }

            // Delegación de clic en la tabla de canales activos
            channelsTbody?.addEventListener('click', function (e) {
                const trigger = e.target.closest('[data-inspect-channel]');
                if (!trigger) return;
                const channelName = trigger.getAttribute('data-inspect-channel');
                if (channelName) {
                    openChannelInspector(channelName);
                }
            });

            // Controles internos del modal
            document.getElementById('btn_modal_toggle_wrap')?.addEventListener('click', function () {
                modalNoWrap = !modalNoWrap;
                this.textContent = modalNoWrap ? 'Ajustar líneas' : 'Scroll horizontal';
                document.querySelectorAll('#modal_ch_events_list .reverb-code-box').forEach((pre) => {
                    pre.classList.toggle('code-nowrap', modalNoWrap);
                });
            });

            document.getElementById('btn_modal_toggle_pause')?.addEventListener('click', function () {
                modalPaused = !modalPaused;
                this.innerHTML = modalPaused
                    ? '<i class="ki-filled ki-to-right text-xs"></i> Reanudar'
                    : '<i class="ki-filled ki-time text-xs"></i> Pausar';
            });

            document.getElementById('btn_modal_clear_events')?.addEventListener('click', function () {
                modalEvents = [];
                renderModalEvents();
            });

            document.getElementById('btn_modal_send_ping')?.addEventListener('click', async function () {
                this.disabled = true;
                try {
                    await fetch(pingUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },
                    });
                } finally {
                    this.disabled = false;
                }
            });

            // Detener polling y listeners al cerrar el modal
            if (modalEl) {
                const observer = new MutationObserver(function () {
                    if (!modalEl.classList.contains('open') && activeChannelName !== null) {
                        stopChannelInspector();
                    }
                });
                observer.observe(modalEl, { attributes: true, attributeFilter: ['class'] });

                modalEl.querySelectorAll('[data-kt-modal-dismiss]').forEach((btn) => {
                    btn.addEventListener('click', stopChannelInspector);
                });
            }
        })();
    </script>
    @endpush
@endsection
