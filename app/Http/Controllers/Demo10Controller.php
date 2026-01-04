<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo10Controller extends Controller
{
    public function index()
    {
        return view('pages.demo10.index', [
            'pageTitle' =>
                'Demo 10 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo10',
        ]);
    }
}
