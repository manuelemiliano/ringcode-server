<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class BackendController extends Controller
{
    public function index()
    {
        return view('pages.dashboards.index', [
            'pageTitle' => 'Backend - Sidebar Layout',
            'pageDescription' => 'Central Hub for Personal Customization',
            'currentDemo' => 'Backend',
        ]);
    }
    public function darksidebar(){ return view('pages.dashboards.darksidebar'); }
}
