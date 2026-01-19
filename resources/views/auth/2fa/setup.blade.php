<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurar 2FA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 h-screen flex items-center justify-center font-inter">

    <div class="bg-white p-8 rounded-xl shadow-lg max-w-lg w-full">
        
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-blue-50 mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-900">Configurar Autenticación de Dos Factores</h1>
            <p class="text-sm text-gray-500 mt-2">
                Escanea el código QR con tu aplicación de autenticación (Google Authenticator, Authy, etc.).
            </p>
        </div>

        <!-- QR Code -->
        <div class="flex justify-center mb-6 p-4 border rounded bg-white">
            {!! $qr_image !!}
        </div>

        <!-- Clave de Texto (Backup) -->
        <div class="text-center mb-6">
            <p class="text-xs text-gray-400 uppercase tracking-wide">O ingresa esta clave manualmente:</p>
            <code class="bg-gray-100 text-gray-800 px-3 py-1 rounded text-sm font-mono select-all">{{ $secret }}</code>
        </div>

        <!-- Formulario de Verificación -->
        <form action="{{ route('2fa.enable') }}" method="POST">
            @csrf
            
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Ingresa el código de 6 dígitos</label>
                <input type="text" name="code" 
                       class="form-input block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring focus:ring-blue-200 text-center text-2xl tracking-widest" 
                       placeholder="000000" maxlength="6" inputmode="numeric" required autofocus autocomplete="one-time-code">
                
                @error('code')
                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-lg transition shadow-md">
                Verificar y Activar
            </button>
        </form>

        <div class="mt-6 text-center border-t pt-4">
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="text-sm text-gray-500 hover:text-gray-900 underline">Cancelar y Cerrar Sesión</button>
            </form>
        </div>
    </div>

</body>
</html>