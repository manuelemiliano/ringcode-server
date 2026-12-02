<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Routing\PublicSiteRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicController extends Controller
{
    /**
     * Despacha la página de inicio pública resolviendo el objetivo activo
     * en PublicSiteRegistry (framework base, package de terceros o app host).
     */
    public function index(Request $request, PublicSiteRegistry $publicSite): Response|View|string
    {
        return $publicSite->dispatch($request);
    }
}
