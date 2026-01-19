<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso de Recuperación</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 h-screen flex items-center justify-center font-inter">

    <div class="bg-white p-8 rounded-xl shadow-lg max-w-md w-full">
        
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-red-50 mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-900">Modo de Recuperación</h1>
            <p class="text-sm text-gray-500 mt-2">
                Ingresa uno de tus códigos de emergencia. <br>
                <span class="text-xs text-red-500 font-bold">Nota: El código dejará de ser válido después de usarlo.</span>
            </p>
        </div>

        <form action="{{ route('2fa.recovery.post') }}" method="POST">
            @csrf
            
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1">Código de Recuperación</label>
                <input type="text" name="recovery_code" 
                       class="form-input block w-full rounded-md border-gray-300 shadow-sm focus:border-red-500 focus:ring focus:ring-red-200 text-center font-mono text-lg" 
                       placeholder="xxxxx-xxxxx" required autofocus>
                
                @error('recovery_code')
                    <p class="text-red-500 text-xs mt-2 text-center">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-lg transition shadow-md mb-4">
                Desbloquear Cuenta
            </button>
        </form>

        <div class="text-center border-t pt-4">
             <a href="{{ route('2fa.challenge') }}" class="text-sm text-blue-600 hover:underline">
                Volver a autenticación normal (TOTP)
            </a>
        </div>
    </div>

</body>
</html>