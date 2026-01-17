<?php

namespace App\View\Components\Backend;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

class NavigationMenu extends Component
{
    /**
     * Nivel 6: Definimos el tipo de la propiedad.
     * Usamos string|null porque el nombre de la ruta puede no existir.
     */
    public ?string $currentRoute;

    /**
     * Create a new component instance.
     */
    public function __construct()
    {
        // Forzamos el tipo a string|null para coincidir con la propiedad
        $this->currentRoute = Route::currentRouteName();
    }

    /**
     * Get the view / contents that represent the component.
     * Nivel 6: El tipo de retorno ya estaba bien, pero mantenemos la consistencia.
     */
    public function render(): View|Closure|string
    {
        return view('components.backend.navigation-menu');
    }
}