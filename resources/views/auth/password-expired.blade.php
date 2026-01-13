<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contraseña Expirada</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 h-screen flex items-center justify-center">

    <div class="bg-white p-8 rounded-lg shadow-lg max-w-md w-full">
        
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-yellow-100 mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-800">Su contraseña ha expirado</h1>
            <p class="text-sm text-gray-500 mt-2">
                Por políticas de seguridad, su contraseña tiene una vigencia de 
                <strong>{{ \App\Models\ConfiguracionSistema::getValor('security_password_lifetime') }} días</strong>. 
                Debe actualizarla para continuar.
            </p>
        </div>

        <!-- Toast de Errores (Si usas el partial, inclúyelo, o usa este simple) -->
        @if ($errors->any())
            <div class="mb-4 p-3 bg-red-50 text-red-700 rounded text-sm">
                <ul class="list-disc list-inside">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('password.expired.update') }}" method="POST">
            @csrf

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700">Contraseña Actual</label>
                <input type="password" name="current_password" class="w-full mt-1 p-2 border rounded focus:ring-2 focus:ring-blue-500 outline-none" required>
            </div>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700">Nueva Contraseña</label>
                <input type="password" name="password" class="w-full mt-1 p-2 border rounded focus:ring-2 focus:ring-blue-500 outline-none" required>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700">Confirmar Nueva</label>
                <input type="password" name="password_confirmation" class="w-full mt-1 p-2 border rounded focus:ring-2 focus:ring-blue-500 outline-none" required>
            </div>

            <button type="submit" class="w-full bg-blue-600 text-white font-bold py-2 px-4 rounded hover:bg-blue-700 transition">
                Actualizar y Acceder
            </button>
        </form>

        <div class="mt-6 text-center">
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="text-sm text-gray-500 hover:text-gray-800 underline">
                    Cerrar sesión
                </button>
            </form>
        </div>
    </div>

</body>
</html>