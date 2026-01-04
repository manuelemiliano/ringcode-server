<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class Demo6Controller extends Controller
{
    public function index()
    {
        return view('pages.demo6.index', [
            'pageTitle' =>
                'Demo 6 - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'demo6',
        ]);
    }
}
