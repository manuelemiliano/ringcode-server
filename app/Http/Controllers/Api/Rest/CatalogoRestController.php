<?php

namespace App\Http\Controllers\Api\Rest;

use App\Http\Controllers\Controller;
use App\Services\External\CatalogoService;
use Illuminate\Http\Request;

class CatalogoRestController extends Controller
{
    protected $service;

    public function __construct(CatalogoService $service)
    {
        $this->service = $service;
    }

    public function index($slug)
    {
        // 1. Llamar al servicio neutro
        $data = $this->service->getOptions($slug);

        // 2. Responder en JSON
        return response()->json([
            'success' => true,
            'data' => $data // O usar CatalogoResource::collection($data) si fueran objetos
        ]);
    }
}