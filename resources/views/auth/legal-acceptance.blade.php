<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $documento->nombre }} - Requerido</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Estilos Markdown */
        .prose h1 { font-size: 1.5rem; font-weight: bold; margin-bottom: 1rem; }
        .prose h2 { font-size: 1.25rem; font-weight: bold; margin-top: 1.5rem; margin-bottom: 0.5rem; }
        .prose p { margin-bottom: 1rem; line-height: 1.6; }
        .prose ul { list-style: disc; padding-left: 1.5rem; margin-bottom: 1rem; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex flex-col items-center pt-10 px-4">

    <div class="bg-white rounded-xl shadow-xl max-w-3xl w-full overflow-hidden flex flex-col max-h-[85vh]">
        
        <!-- Header -->
        <div class="bg-white border-b px-8 py-6 sticky top-0 z-10">
            <div class="flex items-center gap-3">
                <span class="bg-blue-100 text-blue-800 text-xs font-semibold px-2.5 py-0.5 rounded">Importante</span>
                <span class="text-gray-500 text-sm">v{{ $version->version }}</span>
            </div>
            <h1 class="text-2xl font-bold text-gray-900 mt-2">{{ $documento->nombre }}</h1>
            <p class="text-gray-500 text-sm">Por favor lea detenidamente el siguiente documento para continuar.</p>
        </div>

        <!-- Contenido Scrollable -->
        <div class="flex-1 overflow-y-auto p-8 bg-gray-50">
            <div class="prose max-w-none text-gray-700">
                {!! $htmlContent !!}
            </div>
        </div>

        <!-- Footer Acciones -->
        <div class="border-t bg-white px-8 py-6 flex justify-between items-center">
            
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="text-gray-500 hover:text-red-600 text-sm font-medium transition">
                    No acepto (Cerrar Sesión)
                </button>
            </form>

            <form action="{{ route('legal.accept', $documento->id) }}" method="POST">
                @csrf
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg shadow transition transform hover:scale-105 flex items-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                    </svg>
                    He leído y acepto los términos
                </button>
            </form>
        </div>
    </div>

    <div class="mt-4 text-center text-xs text-gray-400">
        Dirección IP: {{ request()->ip() }} &bull; Fecha: {{ now()->format('d/m/Y H:i') }}
    </div>

</body>
</html>