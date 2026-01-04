<?php
// app/View/Components/Demo4/NavigationMenu.php

namespace App\View\Components\Demo4;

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
        return view('components.demo4.navigation-menu');
    }
}
