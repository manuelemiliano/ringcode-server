<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateFullArchitectureMap;
use Illuminate\Http\Request;

class ArchitectureController extends Controller
{
    public function index()
    {
        // Retornamos la vista donde se mostrará el mapa
        return view('admin.architecture.index');
    }

    public function generate()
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