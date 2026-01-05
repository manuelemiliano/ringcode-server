<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class MembersController extends Controller
{
    public function index(){ return view('pages.account.members.index'); }
    public function teams(){ return view('pages.account.members.teams'); }
    public function teaminfo(){ return view('pages.account.members.teaminfo'); }
    public function membersstarter(){ return view('pages.account.members.membersstarter'); }
    public function teammembers(){ return view('pages.account.members.teammembers'); }
    public function importmembers(){ return view('pages.account.members.importmembers'); }
    public function roles(){ return view('pages.account.members.roles'); }
    public function toggler(){ return view('pages.account.members.toggler'); }
    public function check(){ return view('pages.account.members.check'); }
}