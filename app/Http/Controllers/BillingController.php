<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function basic(){ return view('pages.account.billing.basic'); }
    public function enterprise(){ return view('pages.account.billing.enterprise'); }
    public function plans(){ return view('pages.account.billing.plans'); }
    public function history(){ return view('pages.account.billing.history'); }
}
