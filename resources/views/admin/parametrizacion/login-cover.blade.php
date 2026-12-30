@extends('layouts.backend.base')

@section('content')

    {{-- ENCABEZADO --}}
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <h1 class="text-2xl font-semibold leading-none text-mono mb-1.5">
                    Imagen de portada del login
                </h1>
                <div class="flex items-center gap-2 text-sm font-medium">
                    <span class="text-foreground font-medium">
                        Personalice la imagen de fondo de la pantalla de inicio de sesión para los temas claro y oscuro
                    </span>
                    <span class="size-0.75 bg-mono/50 rounded-full"></span>
                    <span class="text-primary font-semibold kt-link-underlined kt-link-dashed">
                        Formato recomendado: {{ strtoupper($preferredFormat) }}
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
                            <span class="kt-badge {{ $format === $preferredFormat ? 'kt-badge-primary' : 'kt-badge-outline' }}">{{ strtoupper($format) }}{{ $format === $preferredFormat ? ' · recomendado' : '' }}</span>
                        @endforeach
                    </span>
                </div>
                @php($ref = reset($slots))
                <div class="flex flex-col gap-1">
                    <span class="text-secondary-foreground">Medida recomendada</span>
                    <span class="font-medium text-mono">{{ $ref['recommended']['width'] }} × {{ $ref['recommended']['height'] }} px</span>
                    <span class="text-xs text-secondary-foreground">Proporción ideal {{ $ref['ratio']['ideal'] }}:1</span>
                </div>
                <div class="flex flex-col gap-1">
                    <span class="text-secondary-foreground">Límites de resolución</span>
                    <span class="font-medium text-mono">Mín. {{ $ref['min']['width'] }} × {{ $ref['min']['height'] }} px · Máx. {{ $ref['max']['width'] }} × {{ $ref['max']['height'] }} px</span>
                    <span class="text-xs text-secondary-foreground">Proporción aceptada de {{ $ref['ratio']['min'] }}:1 a {{ $ref['ratio']['max'] }}:1</span>
                </div>
                <div class="flex flex-col gap-1">
                    <span class="text-secondary-foreground">Peso máximo</span>
                    <span class="font-medium text-mono">{{ $maxKb }} KB ({{ number_format($maxKb / 1024, 1) }} MB)</span>
                    <span class="text-xs text-secondary-foreground">WebP ofrece la mejor relación calidad/peso</span>
                </div>
                <div class="text-xs text-secondary-foreground" style="grid-column: 1 / -1; line-height: 1.6;">
                    La pantalla de inicio de sesión (y sus vistas asociadas de recuperación de contraseña y 2FA) muestra esta imagen
                    en el panel lateral mediante <code>background-size: cover</code>. Se recomienda mantener el elemento visual principal
                    centrado para evitar recortes inesperados en distintos tamaños de pantalla. Si selecciona una imagen que supere el
                    peso o la resolución máxima, el navegador la optimizará automáticamente a WebP conservando su proporción antes de subirla.
                </div>
            </div>
        </div>
    </div>

    {{-- TARJETAS POR IMAGEN DE PORTADA --}}
    <div class="kt-container-fixed">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-7.5">

            @foreach($slots as $slot => $cover)
                <div class="kt-card min-w-full">
                    <div class="kt-card-header">
                        <h3 class="kt-card-title">{{ $cover['label'] }}</h3>
                        @if($cover['is_custom'])
                            <span class="kt-badge kt-badge-success kt-badge-outline">Personalizado</span>
                        @else
                            <span class="kt-badge kt-badge-outline">Original</span>
                        @endif
                    </div>

                    <div class="kt-card-content flex flex-col gap-5">
                        <p class="text-sm text-secondary-foreground">{{ $cover['description'] }}</p>

                        {{-- Vista previa respetando la proporción original de la imagen --}}
                        <div class="flex flex-col gap-2">
                            <span class="text-xs font-medium uppercase text-muted-foreground">Vista previa</span>
                            <div class="overflow-hidden rounded-lg border border-border"
                                 style="display: flex; align-items: center; justify-content: center; height: 220px; background-color: {{ $cover['preview_bg'] === 'dark' ? '#0b0b0d' : '#f8fafc' }};">
                                <img id="preview_{{ $slot }}"
                                     style="max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain;"
                                     src="{{ $cover['url'] }}" data-current-src="{{ $cover['url'] }}" alt="{{ $cover['label'] }}">
                            </div>
                        </div>

                        <ul class="grid grid-cols-2 gap-2 text-xs text-secondary-foreground">
                            <li><span class="font-medium text-mono">Recomendado:</span> {{ $cover['recommended']['width'] }} × {{ $cover['recommended']['height'] }} px</li>
                            <li><span class="font-medium text-mono">Proporción:</span> {{ $cover['ratio']['min'] }}:1 – {{ $cover['ratio']['max'] }}:1</li>
                            <li><span class="font-medium text-mono">Formatos:</span> {{ strtoupper(implode(', ', $formats)) }}</li>
                            <li><span class="font-medium text-mono">Peso máx.:</span> {{ $maxKb }} KB</li>
                        </ul>

                        @can('parametrizacion.login_cover.edit')
                            <form action="{{ route('admin.parametrizacion.login-cover.update', $slot) }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-3">
                                @csrf
                                <label for="cover_{{ $slot }}" class="kt-form-label">Nuevo archivo</label>
                                <input type="file" name="cover" id="cover_{{ $slot }}" class="kt-input" required
                                       accept="{{ collect($formats)->map(fn ($f) => '.'.$f)->implode(',') }},image/webp,image/jpeg,image/png"
                                       data-preview="preview_{{ $slot }}" data-info="info_{{ $slot }}"
                                       data-ratio-min="{{ $cover['ratio']['min'] }}" data-ratio-max="{{ $cover['ratio']['max'] }}"
                                       data-min-w="{{ $cover['min']['width'] }}" data-min-h="{{ $cover['min']['height'] }}"
                                       data-max-w="{{ $cover['max']['width'] }}" data-max-h="{{ $cover['max']['height'] }}"
                                       data-max-kb="{{ $maxKb }}">
                                <span id="info_{{ $slot }}" class="text-xs text-secondary-foreground"></span>

                                <div class="flex flex-wrap items-center justify-end gap-2.5">
                                    <button type="submit" class="kt-btn kt-btn-primary">
                                        <i class="ki-filled ki-cloud-add"></i> Guardar imagen
                                    </button>
                                </div>
                            </form>

                            @if($cover['is_custom'])
                                <form action="{{ route('admin.parametrizacion.login-cover.reset', $slot) }}" method="POST" class="flex justify-end"
                                      onsubmit="return confirm('¿Restablecer la imagen original? El archivo personalizado se eliminará.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="kt-btn kt-btn-outline kt-btn-destructive kt-btn-sm">
                                        <i class="ki-filled ki-arrows-circle"></i> Restablecer original
                                    </button>
                                </form>
                            @endif
                        @else
                            <div class="text-xs text-secondary-foreground flex items-center gap-1.5">
                                <i class="ki-filled ki-lock"></i> No cuenta con permiso para modificar la imagen de portada del login.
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
    // Vista previa, optimización automática a WebP y prevalidación en cliente usando data: URIs
    // (compatible con la CSP img-src del sistema). La validación definitiva ocurre siempre en el servidor.
    (function () {
        const formatSize = (bytes) => {
            if (bytes >= 1024 * 1024) {
                return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
            }
            return Math.max(1, Math.round(bytes / 1024)) + ' KB';
        };

        const canvasToBlob = (canvas, mime, quality) => new Promise((resolve) => {
            canvas.toBlob((blob) => resolve(blob), mime, quality);
        });

        const optimizeImage = async (img, opts) => {
            const maxBytes = opts.maxKb * 1024;
            let targetW = img.naturalWidth;
            let targetH = img.naturalHeight;

            // Ajusta proporcionalmente si excede los límites máximos de resolución.
            if (targetW > opts.maxW || targetH > opts.maxH) {
                const scale = Math.min(opts.maxW / targetW, opts.maxH / targetH);
                targetW = Math.round(targetW * scale);
                targetH = Math.round(targetH * scale);
            }

            // Detecta soporte real de WebP en el navegador; si no, usa JPEG.
            const probe = document.createElement('canvas');
            probe.width = 1;
            probe.height = 1;
            const supportsWebp = probe.toDataURL('image/webp').startsWith('data:image/webp');
            const mime = supportsWebp ? 'image/webp' : 'image/jpeg';
            const ext = supportsWebp ? 'webp' : 'jpg';

            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                return null;
            }

            const qualities = [0.88, 0.80, 0.72, 0.62, 0.50];
            let bestBlob = null;
            let bestW = targetW;
            let bestH = targetH;

            // Intenta primero bajar calidad manteniendo resolución, y si aún supera maxBytes reduce escala proporcionalmente
            // sin bajar de minW / minH.
            for (let step = 0; step < 5; step++) {
                canvas.width = targetW;
                canvas.height = targetH;
                ctx.clearRect(0, 0, targetW, targetH);
                ctx.drawImage(img, 0, 0, targetW, targetH);

                for (const quality of qualities) {
                    const blob = await canvasToBlob(canvas, mime, quality);
                    if (!blob) {
                        continue;
                    }
                    bestBlob = blob;
                    bestW = targetW;
                    bestH = targetH;
                    if (blob.size <= maxBytes) {
                        return { blob, width: bestW, height: bestH, ext, mime };
                    }
                }

                const nextW = Math.round(targetW * 0.85);
                const nextH = Math.round(targetH * 0.85);
                if (nextW < opts.minW || nextH < opts.minH) {
                    break;
                }
                targetW = nextW;
                targetH = nextH;
            }

            return bestBlob ? { blob: bestBlob, width: bestW, height: bestH, ext, mime } : null;
        };

        document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
            const form = input.closest('form');
            const submitBtn = form ? form.querySelector('button[type="submit"]') : null;
            const info = document.getElementById(input.dataset.info);
            const preview = document.getElementById(input.dataset.preview);
            const ratioMin = parseFloat(input.dataset.ratioMin);
            const ratioMax = parseFloat(input.dataset.ratioMax);
            const minW = parseFloat(input.dataset.minW);
            const minH = parseFloat(input.dataset.minH);
            const maxW = parseFloat(input.dataset.maxW);
            const maxH = parseFloat(input.dataset.maxH);
            const maxKb = parseFloat(input.dataset.maxKb);

            let optimizing = false;

            if (form) {
                form.addEventListener('submit', function (event) {
                    const currentFile = input.files && input.files[0];
                    if (optimizing) {
                        event.preventDefault();
                        info.className = 'text-xs text-secondary-foreground';
                        info.textContent = 'Espere un momento mientras se optimiza la imagen...';
                        return;
                    }
                    if (currentFile && currentFile.size > maxKb * 1024) {
                        event.preventDefault();
                        info.className = 'text-xs text-destructive';
                        info.textContent = 'El archivo pesa ' + formatSize(currentFile.size) + ' y supera el máximo permitido de ' + maxKb + ' KB. Reduzca su tamaño antes de subirlo.';
                    }
                });
            }

            input.addEventListener('change', function () {
                const file = this.files[0];

                if (!file) {
                    info.textContent = '';
                    if (preview.dataset.currentSrc) {
                        preview.src = preview.dataset.currentSrc;
                    }
                    return;
                }

                const originalSize = file.size;

                const reader = new FileReader();
                reader.onload = () => {
                    const dataUrl = String(reader.result || '');
                    const img = new Image();
                    img.onload = async () => {
                        const w = img.naturalWidth;
                        const h = img.naturalHeight;
                        const ratio = h > 0 ? w / h : 0;

                        preview.src = dataUrl;

                        const structuralErrors = [];
                        if (ratio < ratioMin || ratio > ratioMax) {
                            structuralErrors.push('Proporción ' + ratio.toFixed(2) + ':1 fuera del rango permitido.');
                        }
                        if (w < minW || h < minH) {
                            structuralErrors.push('Resolución insuficiente (' + Math.round(w) + ' × ' + Math.round(h) + ' px).');
                        }

                        if (structuralErrors.length > 0) {
                            info.className = 'text-xs text-destructive';
                            info.textContent = Math.round(w) + ' × ' + Math.round(h) + ' px · ' + structuralErrors.join(' ');
                            return;
                        }

                        const needsOptimization = originalSize > maxKb * 1024 || w > maxW || h > maxH;

                        if (!needsOptimization) {
                            info.className = 'text-xs text-green-600';
                            info.textContent = Math.round(w) + ' × ' + Math.round(h) + ' px · ' + formatSize(originalSize) + ' · El archivo cumple con las especificaciones.';
                            return;
                        }

                        optimizing = true;
                        if (submitBtn) {
                            submitBtn.disabled = true;
                        }
                        info.className = 'text-xs text-secondary-foreground';
                        info.textContent = 'Optimizando imagen (' + formatSize(originalSize) + ') a WebP...';

                        try {
                            const result = await optimizeImage(img, { maxKb, minW, minH, maxW, maxH });
                            if (!result) {
                                info.className = 'text-xs text-destructive';
                                info.textContent = 'No fue posible optimizar la imagen automáticamente. Pesa ' + formatSize(originalSize) + ' (máx. ' + maxKb + ' KB).';
                                return;
                            }

                            const baseName = file.name.replace(/\.[^.]+$/, '') || 'login-cover';
                            const optimizedFile = new File([result.blob], baseName + '.' + result.ext, {
                                type: result.mime,
                                lastModified: Date.now(),
                            });

                            const dt = new DataTransfer();
                            dt.items.add(optimizedFile);
                            input.files = dt.files;

                            if (optimizedFile.size > maxKb * 1024) {
                                info.className = 'text-xs text-destructive';
                                info.textContent = result.width + ' × ' + result.height + ' px · Tras optimizar pesa ' + formatSize(optimizedFile.size) + ' (máx. ' + maxKb + ' KB).';
                            } else {
                                info.className = 'text-xs text-green-600';
                                info.textContent = 'Optimizada a ' + result.ext.toUpperCase() + ' (' + result.width + ' × ' + result.height + ' px · ' + formatSize(optimizedFile.size) + ', antes ' + formatSize(originalSize) + '). Lista para guardar.';
                            }
                        } catch (e) {
                            info.className = 'text-xs text-destructive';
                            info.textContent = 'Error al optimizar la imagen en el navegador.';
                        } finally {
                            optimizing = false;
                            if (submitBtn) {
                                submitBtn.disabled = false;
                            }
                        }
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
    })();
</script>
@endpush
