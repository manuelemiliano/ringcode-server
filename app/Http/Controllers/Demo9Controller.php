<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo9Controller extends Controller
{
    public function index()
    {
        return view('pages.demo9.index', [
            'pageTitle' =>
                'Demo 9 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo9',
        ]);
    }
}
