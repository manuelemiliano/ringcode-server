<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificación de Seguridad</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 h-screen flex items-center justify-center font-inter">

    <div class="bg-white p-8 rounded-xl shadow-lg max-w-md w-full">
        
        <div class="text-center mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Verificación de Seguridad</h1>
            <p class="text-sm text-gray-500 mt-2">
                Ingresa el código de tu aplicación de autenticación para continuar.
            </p>

            <div class="text-center mb-4">
            <a href="{{ route('2fa.recovery') }}" class="text-sm text-blue-600 hover:text-blue-800 font-medium hover:underline">
                ¿Perdiste tu dispositivo? Usar código de recuperación
            </a>
            </div>
        </div>

        <form action="{{ route('2fa.verify') }}" method="POST">
            @csrf
            
            <div class="mb-6">
                <input type="text" name="code" 
                       class="form-input block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring focus:ring-blue-200 text-center text-3xl tracking-[0.5em] font-bold text-gray-800" 
                       placeholder="______" maxlength="6" inputmode="numeric" required autofocus autocomplete="one-time-code">
                
                @error('code')
                    <p class="text-red-500 text-xs mt-2 text-center">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-lg transition shadow-md mb-4">
                Verificar
            </button>
        </form>
        
        {{-- Opción futura: Usar códigos de recuperación --}}
        {{-- <div class="text-center">
            <a href="#" class="text-sm text-blue-600 hover:underline">Usar código de recuperación</a>
        </div> --}}

        <div class="mt-6 text-center border-t pt-4">
             <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="text-xs text-gray-400 hover:text-gray-600">
                    ¿No tienes acceso? Cerrar sesión
                </button>
            </form>
        </div>
    </div>

</body>
</html>