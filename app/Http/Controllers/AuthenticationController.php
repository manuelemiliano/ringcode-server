<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AuthenticationController extends Controller
{
    public function welcome(){ return view('pages.authentication.welcome'); }
    public function deactivated(){ return view('pages.authentication.deactivated'); }
    public function error404(){ return view('pages.authentication.error404'); }
    public function error500(){ return view('pages.authentication.error500'); }
    public function brand2fa(){ return view('pages.authentication.branded.brand2fa'); }
    public function brandcheck(){ return view('pages.authentication.branded.brandcheck'); }
    public function brandsignin(){ return view('pages.authentication.branded.brandsignin'); }
    public function brandsignup(){ return view('pages.authentication.branded.brandsignup'); }
    public function brandresetenter(){ return view('pages.authentication.branded.brandresetenter'); }
    public function brandresetcheck(){ return view('pages.authentication.branded.brandresetcheck'); }
    public function brandresetchange(){ return view('pages.authentication.branded.brandresetchange'); }
    public function brandresetchanged(){ return view('pages.authentication.branded.brandresetchanged'); }
    public function classiccheck(){ return view('pages.authentication.classic.classiccheck'); }
    public function classic2fa(){ return view('pages.authentication.classic.classic2fa'); }
    public function classicsignin(){ return view('pages.authentication.classic.classicsignin'); }
    public function classicsignup(){ return view('pages.authentication.classic.classicsignup'); }
    public function classicresetchange(){ return view('pages.authentication.classic.classicresetchange'); }
    public function classicresetcheck(){ return view('pages.authentication.classic.classicresetcheck'); }
    public function classicresetenter(){ return view('pages.authentication.classic.classicresetenter'); }
    public function classicresetchanged(){ return view('pages.authentication.classic.classicresetchanged'); }
}