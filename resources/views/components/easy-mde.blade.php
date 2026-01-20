@props(['name', 'id' => null, 'value' => ''])

@php
    // Generar un ID único si no se proporciona uno, para evitar conflictos
    $id = $id ?? 'markdown_' . md5($name . rand());
@endphp

<div wire:ignore class="easy-mde-wrapper">
    <!-- Textarea Oculto Base -->
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        class="hidden"
    >{{ $value }}</textarea>
</div>

{{-- Estilos específicos solo para ajustar bordes (Opcional, si quieres mantener el look Metronic) --}}
@push('styles')

    {{-- 1. Cargar Font Awesome Localmente --}}
    {{-- Usamos @once para que si usas este componente 3 veces, solo cargue el CSS 1 vez --}}
    @once
        <link rel="stylesheet" href="{{ asset('assets/css/font-awesome.min.css') }}">
    @endonce

    <style>
        .easy-mde-wrapper {
            border-radius: 0.5rem 0.5rem 0 0;
            border-color: #E2E8F0;
            background-color: #F8FAFC;
        }
        .easy-mde-wrapper .CodeMirror {
            border-radius: 0 0 0.5rem 0.5rem;
            border-color: #E2E8F0;
            min-height: 300px;
            font-size: 14px;
        }
        .editor-toolbar {
            border: none;
            position: sticky;
            top: 0;
            left: 0;
            z-index: 10;
            background: white;
            opacity: 1;
            margin-left: 1px;
            margin-right: 1px;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            border-top-right-radius: 0.5em;
            border-top-left-radius: 0.5em;
            overflow: hidden;
            color: #949494ff;
            font-size: .8em;
        }
    </style>
@endpush

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const editorElement = document.getElementById('{{ $id }}');
        
        if (editorElement) {
            // Ya no necesitamos esperar scripts externos, EasyMDE ya está en app.js
            // "fullscreen", "side-by-side" << descompone
            const easyMDE = new EasyMDE({
                element: editorElement,
                spellChecker: false,
                forceSync: true,
                status: false,
                autosave: { enabled: false },
                toolbar: ["bold", "italic", "heading", "|", "quote", "unordered-list", "ordered-list", "|", "link", "table", "|", "preview", "|"],
                minHeight: "350px",
                autoDownloadFontAwesome: false,
            });

            setTimeout(() => {
                easyMDE.codemirror.refresh();
            }, 200);
        }
    });
</script>