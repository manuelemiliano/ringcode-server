<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class AdministracionController extends Controller
{
    /**
     * Muestra el panel principal de administración.
     * * @return View
     */
    public function index(): View
    {
        return view('pages.administracion.index', ['pageTitle' => 'Administración']);
    }
}