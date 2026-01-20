<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmar Acceso</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 h-screen flex items-center justify-center font-inter">

    <div class="bg-white p-8 rounded-xl shadow-lg max-w-md w-full">
        
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-blue-50 mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-900">Confirmar Contraseña</h1>
            <p class="text-sm text-gray-500 mt-2">
                Esta es un área segura de la aplicación. Por favor, confirma tu contraseña para continuar.
            </p>
        </div>

        <form action="{{ route('password.confirm.store') }}" method="POST">
            @csrf

            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1">Contraseña</label>
                <input type="password" name="password" 
                       class="form-input block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring focus:ring-blue-200 p-3 outline-none" 
                       placeholder="********" required autofocus autocomplete="current-password">
                
                @error('password')
                    <p class="text-red-500 text-xs mt-2">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex gap-3">
                <!-- Botón Cancelar (Regresa al Dashboard) -->
                <a href="{{ route('administracion.index') }}" class="w-1/2 btn border border-gray-300 text-gray-600 hover:bg-gray-50 py-3 rounded-lg text-center font-medium">
                    Cancelar
                </a>

                <!-- Botón Confirmar -->
                <button type="submit" class="w-1/2 bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-lg transition shadow-md">
                    Confirmar
                </button>
            </div>
        </form>
    </div>

</body>
</html>