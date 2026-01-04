<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo8Controller extends Controller
{
    public function index()
    {
        return view('pages.demo8.index', [
            'pageTitle' =>
                'Demo 8 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo8',
        ]);
    }
}
