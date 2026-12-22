@if(!empty($ssoOrganigramaSync))
<div class="mb-5 rounded-lg px-4 py-3 text-sm flex flex-wrap items-start justify-between gap-3"
     style="background-color: #e0f2fe; border: 1px solid #7dd3fc; color: #0c4a6e;">
    <div class="flex items-start gap-3">
        <i class="ki-filled ki-cloud-change text-xl shrink-0 mt-0.5" style="color: #0284c7;"></i>
        <div class="flex flex-col gap-1">
            <div>
                <strong>Sincronización SSO activa (Modo Solo Lectura):</strong>
                La estructura organizacional, catálogos y adscripciones se administran de forma centralizada desde el <strong>SSO Central</strong>. Las modificaciones locales están deshabilitadas.
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @if(!empty($versionVigente))
                    <span class="kt-badge kt-badge-outline kt-badge-primary kt-badge-sm">
                        Versión vigente: v{{ $versionVigente->numero_version }}
                    </span>
                    @if(!empty($versionVigente->sso_sync_hash))
                        <span class="kt-badge kt-badge-outline kt-badge-secondary kt-badge-sm font-mono" title="Hash SHA-256 de sincronización SSO">
                            Sync SHA-256: {{ \Illuminate\Support\Str::limit($versionVigente->sso_sync_hash, 16, '…') }}
                        </span>
                    @endif
                @else
                    <span class="kt-badge kt-badge-outline kt-badge-warning kt-badge-sm">
                        Pendiente de primera sincronización desde el SSO Central
                    </span>
                @endif
            </div>
        </div>
    </div>
</div>
@endif
