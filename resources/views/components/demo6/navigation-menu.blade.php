<?php
// app/View/Components/Demo6/NavigationMenu.php

namespace App\View\Components\Demo6;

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
        return view('components.demo6.navigation-menu');
    }
}
