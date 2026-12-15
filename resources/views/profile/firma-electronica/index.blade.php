@extends('layouts.backend.base')

@section('content')
<div class="kt-container-fixed space-y-6">
    {{-- Encabezado --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-mono">Mi Firma Electrónica</h1>
            <p class="text-sm text-muted-foreground mt-1">
                Administra tus certificados públicos (.cer) almacenados de forma privada en MinIO y verifica su vigencia ante la CA.
            </p>
        </div>
        <div class="text-xs rounded-lg border border-border bg-muted/30 px-3.5 py-2 space-y-0.5">
            <div><strong>RFC vinculado:</strong> {{ $usuarioRfc ?? 'No configurado' }}</div>
            <div><strong>CURP vinculada:</strong> {{ $usuarioCurp ?? 'No configurada' }}</div>
        </div>
    </div>

    {{-- Aviso de seguridad --}}
    <div class="rounded-lg border border-primary/30 bg-primary/5 px-4 py-3 text-xs flex items-center gap-2.5">
        <i class="ki-filled ki-shield-tick text-primary text-base"></i>
        <span>
            <strong>Privacidad criptográfica:</strong> Solo tu certificado público (<code>.cer</code>) se resguarda en tu bóveda privada.
            Tu llave privada (<code>.key</code>) y contraseña <strong>jamás</strong> se almacenan en el servidor.
        </span>
    </div>

    {{-- Mensajes --}}
    @if (session('success'))
        <div class="rounded-lg border border-success/40 bg-success/10 px-4 py-3 text-sm text-success">
            {{ session('success') }}
        </div>
    @endif
    @if (session('warning'))
        <div class="rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-sm text-warning">
            {{ session('warning') }}
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
            {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Cargar nuevo certificado .cer --}}
    @can('firma_electronica.certificados.manage')
        @if ($storeUserCertificatesEnabled)
            <div class="kt-card">
                <div class="kt-card-header">
                    <h2 class="kt-card-title">Registrar nuevo certificado público (.cer)</h2>
                </div>
                <form action="{{ route('firma-electronica.mis-certificados.store') }}" method="POST" enctype="multipart/form-data" class="kt-card-content p-6 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-muted-foreground mb-1.5">Archivo .cer (máx. {{ $maxCertSizeKb }} KB)</label>
                        <input type="file" name="certificado" accept=".cer,.pem,.crt" class="kt-input w-full text-sm" required>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-muted-foreground mb-1.5">Alias opcional</label>
                        <input type="text" name="alias" maxlength="120" placeholder="Ej. e.firma Personal 2026" class="kt-input w-full text-sm">
                    </div>
                    <div>
                        <label class="inline-flex items-center gap-2 text-sm cursor-pointer pb-2">
                            <input type="checkbox" name="es_predeterminado" value="1" checked>
                            <span>Marcar como predeterminado</span>
                        </label>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="kt-btn kt-btn-primary w-full md:w-auto">
                            <i class="ki-filled ki-cloud-add"></i> Guardar en Bóveda
                        </button>
                    </div>
                </form>
            </div>
        @else
            <div class="rounded-lg border border-border bg-muted/30 px-4 py-3 text-sm text-muted-foreground">
                El almacenamiento de certificados personales en bóveda está deshabilitado por el administrador del sistema.
            </div>
        @endif
    @endcan

    {{-- Listado de certificados del usuario --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        @forelse ($certificados as $cert)
            @php
                $vigencia = $cert->estadoVigencia($alertaDias);
                $dias = $cert->diasRestantesVigencia();
                $badgeVigencia = match ($vigencia->value) {
                    'vigente' => 'kt-badge-success',
                    'proximo_a_vencer' => 'kt-badge-warning',
                    default => 'kt-badge-destructive',
                };
            @endphp
            <div class="kt-card flex flex-col justify-between">
                <div class="kt-card-content p-6 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-base font-semibold text-mono">
                                    {{ $cert->alias ?: ($cert->certificado_sujeto_nombre ?: 'Certificado X.509') }}
                                </h3>
                                @if ($cert->es_predeterminado)
                                    <span class="kt-badge kt-badge-xs kt-badge-primary">Predeterminado</span>
                                @endif
                            </div>
                            <p class="text-xs font-mono text-muted-foreground mt-1">Serie: {{ $cert->certificado_serie }}</p>
                        </div>

                        <div class="flex flex-col items-end gap-1">
                            <span class="kt-badge kt-badge-sm {{ $badgeVigencia }}">
                                {{ $vigencia->label() }}@if($vigencia->value === 'proximo_a_vencer') ({{ $dias }} d)@endif
                            </span>
                            <span class="kt-badge kt-badge-xs {{ $cert->estado_revocacion->value === 'revocado' ? 'kt-badge-destructive' : 'kt-badge-outline' }}">
                                CA: {{ $cert->estado_revocacion->label() }}
                            </span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs text-muted-foreground border-t border-border pt-3">
                        <div><strong class="text-foreground">Titular:</strong> {{ $cert->certificado_sujeto_nombre ?: 'N/D' }}</div>
                        <div><strong class="text-foreground">RFC:</strong> {{ $cert->certificado_sujeto_rfc ?: 'N/D' }}</div>
                        <div><strong class="text-foreground">CURP:</strong> {{ $cert->certificado_sujeto_curp ?: 'N/D' }}</div>
                        <div><strong class="text-foreground">Algoritmo:</strong> {{ $cert->algoritmo_llave_publica ?: 'RSA' }}</div>
                        <div><strong class="text-foreground">Vigente desde:</strong> {{ $cert->vigente_desde?->format('Y-m-d') }}</div>
                        <div><strong class="text-foreground">Vigente hasta:</strong> {{ $cert->vigente_hasta?->format('Y-m-d') }}</div>
                    </div>

                    @if ($cert->ultima_verificacion_en)
                        <p class="text-[11px] text-muted-foreground">
                            Última verificación CA: {{ $cert->ultima_verificacion_en->format('Y-m-d H:i') }} — {{ $cert->detalle_ultima_verificacion }}
                        </p>
                    @endif
                </div>

                <div class="border-t border-border px-6 py-3 bg-muted/20 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        @can('firma_electronica.certificados.verify')
                            <form action="{{ route('firma-electronica.mis-certificados.verify', $cert) }}" method="POST">
                                @csrf
                                <button type="submit" class="kt-btn kt-btn-xs kt-btn-outline">
                                    Verificar vigencia y estado ante CA
                                </button>
                            </form>
                            <button
                                type="button"
                                data-open-test-key
                                data-action="{{ route('firma-electronica.mis-certificados.test-key', $cert) }}"
                                data-serie="{{ $cert->certificado_serie }}"
                                class="kt-btn kt-btn-xs kt-btn-outline"
                            >
                                Probar mi llave privada (.key)
                            </button>
                        @endcan
                    </div>

                    <div class="flex items-center gap-2">
                        @can('firma_electronica.certificados.manage')
                            @if (! $cert->es_predeterminado)
                                <form action="{{ route('firma-electronica.mis-certificados.default', $cert) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="kt-btn kt-btn-xs kt-btn-ghost">Predeterminado</button>
                                </form>
                            @endif
                            <form action="{{ route('firma-electronica.mis-certificados.destroy', $cert) }}" method="POST" onsubmit="return confirm('¿Eliminar este certificado de tu bóveda personal y de MinIO?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="kt-btn kt-btn-xs kt-btn-destructive">Eliminar</button>
                            </form>
                        @endcan
                    </div>
                </div>
            </div>
        @empty
            <div class="lg:col-span-2 kt-card p-10 text-center text-sm text-muted-foreground">
                Aún no tienes certificados registrados en tu bóveda personal.
            </div>
        @endforelse
    </div>
</div>

{{-- Modal efímero para probar correspondencia .key --}}
<div id="modal-probar-llave" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-xs p-4">
    <div class="w-full max-w-md rounded-xl border border-border bg-background text-foreground shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between border-b border-border px-5 py-3.5">
            <h3 class="text-sm font-semibold text-mono">Probar llave privada (.key)</h3>
            <button type="button" onclick="cerrarModalProbarLlave()" class="kt-btn kt-btn-xs kt-btn-ghost">Cerrar</button>
        </div>
        <form id="form-probar-llave" method="POST" enctype="multipart/form-data" class="p-5 space-y-4">
            @csrf
            <p class="text-xs text-muted-foreground">
                Certificado serie: <code id="test-key-serie" class="font-mono"></code>. La validación es efímera en memoria; tu llave jamás se guarda.
            </p>
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">Archivo de llave privada (.key)</label>
                <input type="file" name="llave_privada" accept=".key,.pem" class="kt-input w-full text-sm" required>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted-foreground mb-1">Contraseña</label>
                <input type="password" name="contrasena_llave" autocomplete="off" class="kt-input w-full text-sm" required>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="cerrarModalProbarLlave()" class="kt-btn kt-btn-sm kt-btn-outline">Cancelar</button>
                <button type="submit" class="kt-btn kt-btn-sm kt-btn-primary">Validar correspondencia</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function cerrarModalProbarLlave() {
        const modal = document.getElementById('modal-probar-llave');
        const form = document.getElementById('form-probar-llave');
        if (form) form.reset();
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }

    document.querySelectorAll('[data-open-test-key]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modal = document.getElementById('modal-probar-llave');
            const form = document.getElementById('form-probar-llave');
            const serie = document.getElementById('test-key-serie');
            if (form) {
                form.reset();
                form.action = btn.dataset.action || '';
            }
            if (serie) serie.textContent = btn.dataset.serie || '';
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }
        });
    });
</script>
@endpush
