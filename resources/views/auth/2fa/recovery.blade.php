<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Códigos de Recuperación</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 h-screen flex items-center justify-center font-inter">

    <div class="bg-white p-8 rounded-xl shadow-lg max-w-lg w-full text-center">
        
        <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-green-100 mb-4">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
        </div>

        <h1 class="text-2xl font-bold text-gray-900">¡2FA Activado!</h1>
        <p class="text-sm text-gray-500 mt-2 mb-6">
            Guarda estos códigos de recuperación en un lugar seguro. Si pierdes tu teléfono, son la única forma de acceder a tu cuenta.
        </p>

        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 mb-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 text-left">
                @foreach($codes as $code)
                    <div class="font-mono text-sm text-gray-700 bg-white border px-2 py-1 rounded">
                        {{ $code }}
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex gap-3">
            <button onclick="window.print()" class="flex-1 btn btn-light border border-gray-300 py-2 rounded-lg text-gray-700 hover:bg-gray-50">
                Imprimir / PDF
            </button>
            <a href="{{ route('administracion.index') }}" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 rounded-lg flex items-center justify-center">
                Continuar
            </a>
        </div>
    </div>

</body>
</html>