<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateFullArchitectureMap;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class ArchitectureController extends Controller
{
    // FIX NIVEL 9: Declarar retorno View explícitamente
    public function index(): View
    {
        // Retornamos la vista donde se mostrará el mapa
        $mapaPath = 'architecture/full_flow_map.svg';
        $mapaUrl = Storage::disk('s3')->url($mapaPath);
        return view('admin.architecture.index', compact('mapaUrl'));
    }

    // FIX NIVEL 9: Declarar retorno JsonResponse explícitamente
    public function generate(): JsonResponse
    {
        // EJECUCIÓN PROACTIVA: Despachamos el Job a Horizon
        // Esto libera al usuario inmediatamente mientras Python trabaja
        GenerateFullArchitectureMap::dispatch();

        return response()->json([
            'message' => 'El motor de Python ha comenzado el escaneo recursivo.',
            'status' => 'El motor de Python ha comenzado el escaneo recursivo'
        ]);
    }
}