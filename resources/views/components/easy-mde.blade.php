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

<!-- Inyección de Estilos (Solo una vez) -->
@push('styles')
    @once
        <link rel="stylesheet" href="https://unpkg.com/easymde/dist/easymde.min.css">
        <style>
            /* Ajustes para que se vea bien en Metronic/Tailwind */
            .easy-mde-wrapper .editor-toolbar {
                border-radius: 0.5rem 0.5rem 0 0;
                border-color: #E2E8F0; /* Slate-200 */
                background-color: #F8FAFC; /* Slate-50 */
            }
            .easy-mde-wrapper .CodeMirror {
                border-radius: 0 0 0.5rem 0.5rem;
                border-color: #E2E8F0;
                min-height: 300px;
                font-size: 14px;
            }
            .easy-mde-wrapper .editor-statusbar {
                display: none; /* Opcional: Ocultar barra de estado inferior */
            }
        </style>
    @endonce
@endpush

<!-- Inyección de Scripts (Solo una vez) -->
@push('scripts')
    @once
        <script src="https://unpkg.com/easymde/dist/easymde.min.js"></script>
    @endonce

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const editorElement = document.getElementById('{{ $id }}');
            
            if (editorElement) {
                const easyMDE = new EasyMDE({
                    element: editorElement,
                    spellChecker: false, // Desactiva corrección ortográfica (suele marcar código como error)
                    forceSync: true,     // VITAL: Sincroniza datos con el textarea nativo al escribir
                    status: false,       // Oculta barra de estado
                    autosave: {
                        enabled: false,
                    },
                    toolbar: [
                        "bold", "italic", "heading", "|", 
                        "quote", "unordered-list", "ordered-list", "|",
                        "link", "table", "|", 
                        "preview", "side-by-side", "fullscreen", "|"
                    ],
                    minHeight: "350px",
                });

                // Fix para que EasyMDE se renderice correctamente si está en un tab oculto o modal
                setTimeout(() => {
                    easyMDE.codemirror.refresh();
                }, 200);
            }
        });
    </script>
@endpush