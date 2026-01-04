<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo2Controller extends Controller
{
    public function index()
    {
        return view('pages.demo2.index', [
            'pageTitle' =>
                'Demo 2 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo2',
        ]);
    }
}
