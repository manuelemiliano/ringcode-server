@extends('layouts.backend.base')

@section('content')
<div class="max-w-4xl mx-auto">
    <div class="kt-card">
        <div class="kt-card-header border-b border-gray-200 py-4 px-6">
            <h3 class="font-bold text-gray-800 text-lg">Parámetros Globales del Sistema</h3>
        </div>

        <form action="{{ route('admin.config.update') }}" method="POST">
            @csrf
            @method('PUT')

            <div class="p-6 space-y-8">
                
                @foreach($configs as $config)
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 border rounded-lg bg-gray-50/50 hover:bg-white transition hover:shadow-sm">
                        
                        <!-- Etiqueta y Descripción -->
                        <div class="flex-1">
                            <label for="{{ $config->clave }}" class="block text-gray-800 font-bold mb-1">
                                {{ ucfirst(str_replace('_', ' ', $config->clave)) }}
                            </label>
                            <p class="text-sm text-gray-500">{{ $config->descripcion }}</p>
                            <p class="text-xs text-gray-400 font-mono mt-1">Key: {{ $config->clave }}</p>
                        </div>

                        <!-- Input Dinámico -->
                        <div class="w-full sm:w-48">
                            
                            {{-- CASO 1: BOOLEANO (Switch) --}}
                            @if($config->tipo_dato === 'boolean')
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="{{ $config->clave }}" id="{{ $config->clave }}" value="true" class="sr-only peer"
                                        {{ $config->valor === 'true' || $config->valor === '1' ? 'checked' : '' }}>
                                    <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></div>
                                    <span class="ml-3 text-sm font-medium text-gray-900" id="label_{{ $config->clave }}">
                                        {{ ($config->valor === 'true' || $config->valor === '1') ? 'Activado' : 'Desactivado' }}
                                    </span>
                                </label>
                                
                                {{-- Script inline simple para cambiar el texto del switch --}}
                                <script>
                                    document.getElementById('{{ $config->clave }}').addEventListener('change', function() {
                                        document.getElementById('label_{{ $config->clave }}').innerText = this.checked ? 'Activado' : 'Desactivado';
                                    });
                                </script>

                            {{-- CASO 2: NUMÉRICO --}}
                            @elseif($config->tipo_dato === 'number')
                                <input type="number" name="{{ $config->clave }}" id="{{ $config->clave }}" 
                                       class="form-control text-center font-bold" 
                                       value="{{ $config->valor }}">

                            {{-- CASO 3: TEXTO (Default) --}}
                            @else
                                <input type="text" name="{{ $config->clave }}" id="{{ $config->clave }}" 
                                       class="form-control" 
                                       value="{{ $config->valor }}">
                            @endif

                        </div>
                    </div>
                @endforeach

            </div>

            <div class="kt-card-footer border-t border-gray-200 py-4 px-6 flex justify-end">
                <button type="submit" class="btn btn-primary">
                    Guardar Cambios
                </button>
            </div>
        </form>
    </div>
</div>
@endsection