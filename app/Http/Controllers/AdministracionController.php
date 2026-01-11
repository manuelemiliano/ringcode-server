<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AdministracionController extends Controller
{
    public function index(){ 
        $user = auth()->user();
        return view('pages.administracion.index', compact('user')); 
    }

}
