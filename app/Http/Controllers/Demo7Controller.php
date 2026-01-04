<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo7Controller extends Controller
{
    public function index()
    {
        return view('pages.demo7.index', [
            'pageTitle' =>
                'Demo 7 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo7',
        ]);
    }
}
