<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function index(){ return view('pages.profile.profiles.index'); }
    public function creator(){ return view('pages.profile.profiles.creator'); }
    public function company(){ return view('pages.profile.profiles.company'); }
    public function nft(){ return view('pages.profile.profiles.nft'); }
    public function blogger(){ return view('pages.profile.profiles.blogger'); }
    public function crm(){ return view('pages.profile.profiles.crm'); }
    public function gamer(){ return view('pages.profile.profiles.gamer'); }
    public function feeds(){ return view('pages.profile.profiles.feeds'); }
    public function plain(){ return view('pages.profile.profiles.plain'); }
    public function modal(){ return view('pages.profile.profiles.modal'); }

    public function works(){ return view('pages.profile.works'); }
    public function teams(){ return view('pages.profile.teams'); }
    public function network(){ return view('pages.profile.network'); }
    public function activity(){ return view('pages.profile.activity'); }
    public function empty(){ return view('pages.profile.empty'); }
    
    public function card(){ return view('pages.profile.campaigns.card'); }
    public function list(){ return view('pages.profile.campaigns.list'); }
}
