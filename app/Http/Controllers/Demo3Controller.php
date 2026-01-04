<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo3Controller extends Controller
{
    public function index()
    {
        return view('pages.demo3.index', [
            'pageTitle' =>
                'Demo 3 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo3',
        ]);
    }
}
