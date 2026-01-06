<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function product(){ return view('pages.store.product'); }
    public function shopping(){ return view('pages.store.shopping'); }
    public function wishlist(){ return view('pages.store.wishlist'); }
    public function home(){ return view('pages.store.home'); }
    public function orders(){ return view('pages.store.orders'); }
    public function receipt(){ return view('pages.store.receipt'); }
    public function searchgrid(){ return view('pages.store.searchgrid'); }
    public function searchlist(){ return view('pages.store.searchlist'); }
    
    public function checkoutplaced(){ return view('pages.store.checkout.checkoutplaced'); }
    public function checkoutsummary(){ return view('pages.store.checkout.checkoutsummary'); }
    public function checkoutpayment(){ return view('pages.store.checkout.checkoutpayment'); }
    public function checkoutshipping(){ return view('pages.store.checkout.checkoutshipping'); }
}