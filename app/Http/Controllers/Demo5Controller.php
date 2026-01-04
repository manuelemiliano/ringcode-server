<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo5Controller extends Controller
{
    public function index()
    {
        return view('pages.demo5.index', [
            'pageTitle' =>
                'Demo 5 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo5',
        ]);
    }
}
