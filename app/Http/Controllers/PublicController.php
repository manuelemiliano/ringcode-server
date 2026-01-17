<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class PublicController extends Controller
{
    /**
     * Muestra la página de inicio pública.
     * * @return View
     */
    public function index(): View
    {
        return view('pages.public.index', [
            'pageTitle' => 'Site',
        ]);
    }
}