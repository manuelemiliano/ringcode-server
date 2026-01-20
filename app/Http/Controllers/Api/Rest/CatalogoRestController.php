<?php

namespace App\Http\Controllers\Api\Rest;

use App\Http\Controllers\Controller;
use App\Services\External\CatalogoService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CatalogoRestController extends Controller
{
    protected CatalogoService $service;

    public function __construct(CatalogoService $service)
    {
        $this->service = $service;
    }

    /**
     * @param string $slug
     * @return JsonResponse
     */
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