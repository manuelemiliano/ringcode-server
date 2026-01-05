<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ProjectsController extends Controller
{
    public function columns3(){ return view('pages.profile.projects.columns3'); }
    public function columns2(){ return view('pages.profile.projects.columns2'); }
}
