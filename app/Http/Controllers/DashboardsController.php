<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardsController extends Controller
{
    public function index(){ return view('pages.dashboards.index', [
            'pageTitle' => 'Algo'
        ]); }
    public function darksidebar(){ return view('pages.dashboards.index'); }
}
