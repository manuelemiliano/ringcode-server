<?php

namespace App\Http\Controllers;

class AdministracionController extends Controller
{
    public function index()
    {
        return view('pages.administracion.index', ['pageTitle' => 'Administración']);
    }
}
