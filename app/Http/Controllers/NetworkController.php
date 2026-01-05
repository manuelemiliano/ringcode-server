<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NetworkController extends Controller
{
    public function index(){ return view('pages.network.index'); }
    public function cardmini(){ return view('pages.network.usercards.cardmini'); }
    public function cardteam(){ return view('pages.network.usercards.cardteam'); }
    public function cardauthor(){ return view('pages.network.usercards.cardauthor'); }
    public function cardnft(){ return view('pages.network.usercards.cardnft'); }
    public function cardsocial(){ return view('pages.network.usercards.cardsocial'); }
    public function tableteam(){ return view('pages.network.usertable.tableteam'); }
    public function tableroster(){ return view('pages.network.usertable.tableroster'); }
    public function tablemarket(){ return view('pages.network.usertable.tablemarket'); }
    public function tablesaas(){ return view('pages.network.usertable.tablesaas'); }
    public function tablestore(){ return view('pages.network.usertable.tablestore'); }
    public function tablevisitors(){ return view('pages.network.usertable.tablevisitors'); }

}