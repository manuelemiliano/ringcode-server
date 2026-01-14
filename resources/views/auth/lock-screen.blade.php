<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sesión Bloqueada</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 h-screen flex items-center justify-center bg-opacity-95" style="background-image: url('...'); background-size: cover;">

    <div class="bg-white p-8 rounded-xl shadow-2xl max-w-sm w-full text-center relative overflow-hidden">
        <div class="absolute top-0 left-0 w-full h-2 bg-blue-600"></div>

        <!-- Avatar -->
        <div class="mx-auto w-24 h-24 rounded-full border-4 border-white shadow-lg -mt-12 bg-gray-200 overflow-hidden relative mb-4">
            @if($user->getConfig('avatar'))
                <img src="{{ asset('storage/'.$user->getConfig('avatar')) }}" class="w-full h-full object-cover">
            @else
                <div class="flex items-center justify-center h-full text-3xl font-bold text-gray-500">
                    {{ substr($user->nombres, 0, 1) }}
                </div>
            @endif
        </div>

        <h2 class="text-xl font-bold text-gray-800">{{ $user->nombres }} {{ $user->apellido_paterno }}</h2>
        <p class="text-gray-500 text-sm mb-6">Sesión bloqueada por inactividad</p>

        @if ($errors->any())
            <div class="text-red-500 text-xs mb-3 text-left">
                {{ $errors->first('password') }}
            </div>
        @endif

        <form action="{{ route('system.lock.unlock') }}" method="POST">
            @csrf
            <div class="mb-4 text-left">
                <label class="text-xs font-bold text-gray-600 uppercase">Contraseña</label>
                <input type="password" name="password" class="w-full mt-1 p-3 border rounded-lg bg-gray-50 focus:ring-2 focus:ring-blue-500 outline-none" placeholder="Ingresa tu contraseña" autofocus required>
            </div>

            <button type="submit" class="w-full bg-blue-600 text-white font-bold py-3 rounded-lg hover:bg-blue-700 transition">
                Desbloquear
            </button>
        </form>

        <div class="mt-6 border-t pt-4">
            <p class="text-xs text-gray-400">¿No eres tú?</p>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="text-sm text-blue-600 hover:underline font-medium">Cerrar sesión</button>
            </form>
        </div>
    </div>

</body>
</html>