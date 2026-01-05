<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class SecurityController extends Controller
{
    public function index(){ return view('pages.account.security.index'); }
    public function overview(){ return view('pages.account.security.overview'); }
    public function ipaddresses(){ return view('pages.account.security.ipaddresses'); }
    public function privacy(){ return view('pages.account.security.privacy'); }
    public function device(){ return view('pages.account.security.device'); }
    public function backup(){ return view('pages.account.security.backup'); }
    public function sessions(){ return view('pages.account.security.sessions'); }
    public function log(){ return view('pages.account.security.log'); }
}
