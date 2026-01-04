<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo4Controller extends Controller
{
    public function index()
    {
        return view('pages.demo4.index', [
            'pageTitle' =>
                'Demo 4 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo4',
        ]);
    }
}
