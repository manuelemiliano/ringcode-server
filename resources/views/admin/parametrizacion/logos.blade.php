@extends('layouts.backend.base')

@section('content')

    {{-- ENCABEZADO --}}
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <h1 class="text-2xl font-semibold leading-none text-mono mb-1.5">
                    Logotipos del sistema
                </h1>
                <div class="flex items-center gap-2 text-sm font-medium">
                    <span class="text-foreground font-medium">
                        Personalice el logotipo del menú lateral para los temas claro y oscuro
                    </span>
                    <span class="size-0.75 bg-mono/50 rounded-full"></span>
                    <span class="text-primary font-semibold kt-link-underlined kt-link-dashed">
                        Formato recomendado: SVG
                    </span>
                </div>
            </div>
        </div>
    </div>

    {{-- ESPECIFICACIONES GENERALES --}}
    <div class="kt-container-fixed mb-7.5">
        <div class="kt-card">
            <div class="kt-card-header">
                <h3 class="kt-card-title flex items-center gap-2">
                    <i class="ki-filled ki-information-2 text-primary"></i>
                    Especificaciones técnicas
                </h3>
            </div>
            <div class="kt-card-content grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5 text-sm">
                <div class="flex flex-col gap-1">
                    <span class="text-secondary-foreground">Formatos admitidos</span>
                    <span class="font-medium text-mono">
                        @foreach($formats as $format)
                            <span class="kt-badge {{ $format === 'svg' ? 'kt-badge-primary' : 'kt-badge-outline' }}">{{ strtoupper($format) }}{{ $format === 'svg' ? ' · recomendado' : '' }}</span>
                        @endforeach
                    </span>
                </div>
                @php($ref = reset($slots))
                <div class="flex flex-col gap-1">
                    <span class="text-secondary-foreground">Medida recomendada</span>
                    <span class="font-medium text-mono">{{ $ref['recommended']['width'] }} × {{ $ref['recommended']['height'] }} px</span>
                    <span class="text-xs text-secondary-foreground">Proporción ideal {{ $ref['ratio']['ideal'] }}:1 (horizontal)</span>
                </div>
                <div class="flex flex-col gap-1">
                    <span class="text-secondary-foreground">Límites (PNG / WebP)</span>
                    <span class="font-medium text-mono">Mín. {{ $ref['min']['width'] }} × {{ $ref['min']['height'] }} px · Máx. {{ $ref['max']['width'] }} × {{ $ref['max']['height'] }} px</span>
                    <span class="text-xs text-secondary-foreground">Proporción aceptada de {{ $ref['ratio']['min'] }}:1 a {{ $ref['ratio']['max'] }}:1</span>
                </div>
                <div class="flex flex-col gap-1">
                    <span class="text-secondary-foreground">Peso máximo</span>
                    <span class="font-medium text-mono">{{ $maxKb }} KB</span>
                    <span class="text-xs text-secondary-foreground">Fondo transparente, sin márgenes sobrantes</span>
                </div>
                <div class="text-xs text-secondary-foreground" style="grid-column: 1 / -1; line-height: 1.6;">
                    El menú lateral muestra el logotipo con una altura de 34&nbsp;px y ajusta el ancho de forma proporcional mediante estilos;
                    aun así, respetar las medidas garantiza nitidez y alineación correctas. En SVG se toma la proporción del atributo
                    <code>viewBox</code>; el archivo no debe incluir scripts, eventos, <code>&lt;foreignObject&gt;</code> ni referencias externas
                    (exporte como “SVG optimizado / plano” y convierta los textos a trazos).
                </div>
            </div>
        </div>
    </div>

    {{-- TARJETAS POR LOGOTIPO --}}
    <div class="kt-container-fixed">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">

            @foreach($slots as $slot => $logo)
                <div class="kt-card min-w-full">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">{{ $logo['label'] }}</h3>
                        @if($logo['is_custom'])
                            <span class="kt-badge kt-badge-success kt-badge-outline">Personalizado</span>
                        @else
                            <span class="kt-badge kt-badge-outline">Original</span>
                        @endif
                    </div>

                    <div class="kt-card-content flex flex-col gap-5">
                        <p class="text-sm text-secondary-foreground">{{ $logo['description'] }}</p>

                        {{-- Vista previa simulando el encabezado del sidebar --}}
                        <div class="flex flex-col gap-2">
                            <span class="text-xs font-medium uppercase text-muted-foreground">Vista previa</span>
                            <div class="flex items-center h-[70px] px-5 rounded-lg border border-border" style="background-color: {{ $logo['preview_bg'] === 'dark' ? '#0b0b0d' : '#ffffff' }};">
                                <img id="preview_{{ $slot }}" class="min-h-[34px] max-w-none" style="height: 34px; width: auto;" src="{{ $logo['url'] }}" data-current-src="{{ $logo['url'] }}" alt="{{ $logo['label'] }}">
                            </div>
                        </div>

                        <ul class="grid grid-cols-2 gap-2 text-xs text-secondary-foreground">
                            <li><span class="font-medium text-mono">Recomendado:</span> {{ $logo['recommended']['width'] }} × {{ $logo['recommended']['height'] }} px</li>
                            <li><span class="font-medium text-mono">Proporción:</span> {{ $logo['ratio']['min'] }}:1 – {{ $logo['ratio']['max'] }}:1</li>
                            <li><span class="font-medium text-mono">Formatos:</span> {{ strtoupper(implode(', ', $formats)) }}</li>
                            <li><span class="font-medium text-mono">Peso máx.:</span> {{ $maxKb }} KB</li>
                        </ul>

                        @can('parametrizacion.logos.edit')
                            <form action="{{ route('admin.parametrizacion.logos.update', $slot) }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-3">
                                @csrf
                                <label for="logo_{{ $slot }}" class="kt-form-label">Nuevo archivo</label>
                                <input type="file" name="logo" id="logo_{{ $slot }}" class="kt-input" required
                                       accept="{{ collect($formats)->map(fn ($f) => '.'.$f)->implode(',') }},image/svg+xml,image/png,image/webp"
                                       data-preview="preview_{{ $slot }}" data-info="info_{{ $slot }}"
                                       data-ratio-min="{{ $logo['ratio']['min'] }}" data-ratio-max="{{ $logo['ratio']['max'] }}"
                                       data-min-w="{{ $logo['min']['width'] }}" data-min-h="{{ $logo['min']['height'] }}"
                                       data-max-kb="{{ $maxKb }}">
                                <span id="info_{{ $slot }}" class="text-xs text-secondary-foreground"></span>

                                <div class="flex flex-wrap items-center justify-end gap-2.5">
                                    <button type="submit" class="kt-btn kt-btn-primary">
                                        <i class="ki-filled ki-cloud-add"></i> Guardar logotipo
                                    </button>
                                </div>
                            </form>

                            @if($logo['is_custom'])
                                <form action="{{ route('admin.parametrizacion.logos.reset', $slot) }}" method="POST" class="flex justify-end"
                                      onsubmit="return confirm('¿Restablecer el logotipo original? El archivo personalizado se eliminará.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="kt-btn kt-btn-outline kt-btn-destructive kt-btn-sm">
                                        <i class="ki-filled ki-arrows-circle"></i> Restablecer original
                                    </button>
                                </form>
                            @endif
                        @else
                            <div class="text-xs text-secondary-foreground flex items-center gap-1.5">
                                <i class="ki-filled ki-lock"></i> No cuenta con permiso para modificar los logotipos.
                            </div>
                        @endcan
                    </div>
                </div>
            @endforeach

        </div>
    </div>

@endsection

@push('scripts')
<script>
    // Vista previa y prevalidación en cliente usando data: URIs (compatible con la CSP img-src del sistema).
    // La validación definitiva ocurre siempre en el servidor.
    document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
        input.addEventListener('change', function () {
            const file = this.files[0];
            const info = document.getElementById(this.dataset.info);
            const preview = document.getElementById(this.dataset.preview);
            const ratioMin = parseFloat(this.dataset.ratioMin);
            const ratioMax = parseFloat(this.dataset.ratioMax);
            const minW = parseFloat(this.dataset.minW);
            const minH = parseFloat(this.dataset.minH);
            const maxKb = parseFloat(this.dataset.maxKb);

            if (!file) {
                info.textContent = '';
                if (preview.dataset.currentSrc) {
                    preview.src = preview.dataset.currentSrc;
                }
                return;
            }

            const warnings = [];
            if (file.size > maxKb * 1024) {
                warnings.push('Pesa ' + Math.round(file.size / 1024) + ' KB (máx. ' + maxKb + ' KB).');
            }

            const renderFeedback = (w, h, isSvg) => {
                if (w > 0 && h > 0) {
                    const ratio = w / h;
                    if (ratio < ratioMin || ratio > ratioMax) {
                        warnings.push('Proporción ' + ratio.toFixed(2) + ':1 fuera del rango permitido.');
                    }
                    if (!isSvg && (w < minW || h < minH)) {
                        warnings.push('Resolución insuficiente (' + Math.round(w) + ' × ' + Math.round(h) + ' px).');
                    }
                }
                info.className = 'text-xs ' + (warnings.length ? 'text-destructive' : 'text-green-600');
                const dims = (w > 0 && h > 0) ? (isSvg ? 'SVG ' : '') + Math.round(w) + ' × ' + Math.round(h) + ' · ' : '';
                info.textContent = dims + (warnings.length ? warnings.join(' ') : 'El archivo cumple con las especificaciones.');
            };

            const isSvg = /\.svg$/i.test(file.name) || file.type === 'image/svg+xml';

            if (isSvg) {
                const reader = new FileReader();
                reader.onload = () => {
                    const svgText = String(reader.result || '');
                    const doc = new DOMParser().parseFromString(svgText, 'image/svg+xml');
                    const svgEl = doc.documentElement;

                    if (!svgEl || svgEl.nodeName.toLowerCase() !== 'svg' || doc.querySelector('parsererror')) {
                        info.className = 'text-xs text-destructive';
                        info.textContent = 'El archivo no es un SVG válido.';
                        return;
                    }

                    let w = 0, h = 0;
                    const vb = (svgEl.getAttribute('viewBox') || '').trim();
                    if (vb) {
                        const parts = vb.split(/[\s,]+/).map(Number);
                        if (parts.length === 4 && parts[2] > 0 && parts[3] > 0) {
                            w = parts[2];
                            h = parts[3];
                        }
                    }
                    if (!w || !h) {
                        const rawW = svgEl.getAttribute('width') || '';
                        const rawH = svgEl.getAttribute('height') || '';
                        if (!rawW.includes('%') && !rawH.includes('%')) {
                            w = parseFloat(rawW) || 0;
                            h = parseFloat(rawH) || 0;
                        }
                    }

                    if (!w || !h) {
                        warnings.push('El SVG debe declarar viewBox o width/height.');
                    }

                    const dataUrl = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgText);
                    preview.src = dataUrl;
                    renderFeedback(w, h, true);
                };
                reader.onerror = () => {
                    info.className = 'text-xs text-destructive';
                    info.textContent = 'No fue posible leer el archivo SVG.';
                };
                reader.readAsText(file);
                return;
            }

            const reader = new FileReader();
            reader.onload = () => {
                const dataUrl = String(reader.result || '');
                const img = new Image();
                img.onload = () => {
                    preview.src = dataUrl;
                    renderFeedback(img.naturalWidth, img.naturalHeight, false);
                };
                img.onerror = () => {
                    info.className = 'text-xs text-destructive';
                    info.textContent = 'No fue posible previsualizar el archivo.';
                };
                img.src = dataUrl;
            };
            reader.onerror = () => {
                info.className = 'text-xs text-destructive';
                info.textContent = 'No fue posible leer el archivo.';
            };
            reader.readAsDataURL(file);
        });
    });
</script>
@endpush
