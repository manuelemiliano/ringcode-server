<?php
// app/View/Components/Demo5/NavigationMenu.php

namespace App\View\Components\Demo5;

use Illuminate\View\Component;

class NavigationMenu extends Component
{
    public $activeRoute;

    public function __construct($activeRoute = null)
    {
        $this->
        activeRoute = $activeRoute ?? request()->route()->getName();
    }

    public function render()
    {
        return view('components.demo5.navigation-menu');
    }
}
