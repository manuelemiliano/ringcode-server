<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function index(){ return view('pages.account.home.started'); }
    public function user(){ return view('pages.account.home.user'); }
    public function company(){ return view('pages.account.home.company'); }
    public function sidebar(){ return view('pages.account.home.sidebar'); }
    public function enterprise(){ return view('pages.account.home.enterprise'); }
    public function plain(){ return view('pages.account.home.plain'); }
    public function modal(){ return view('pages.account.home.modal'); }

    public function integrations(){ return view('pages.account.integrations'); }
    public function notifications(){ return view('pages.account.notifications'); }
    public function apikeys(){ return view('pages.account.apikeys'); }
    public function appearance(){ return view('pages.account.appearance'); }
    public function invite(){ return view('pages.account.invite'); }
    public function activity(){ return view('pages.account.activity'); }
}
