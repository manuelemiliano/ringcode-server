<?php
// app/View/Components/Demo2/NavigationMenu.php

namespace App\View\Components\Demo2;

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
        return view('components.demo2.navigation-menu');
    }
}
