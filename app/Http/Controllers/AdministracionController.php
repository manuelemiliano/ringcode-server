<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Services\AdminDashboardService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdministracionController extends Controller
{
    public function __construct(
        private readonly AdminDashboardService $dashboardService
    ) {}

    /**
     * Muestra el panel principal de administración.
     *
     * @return View
     */
    public function index(): View
    {
        /** @var Usuario|null $currentUser */
        $currentUser = Auth::user();

        $dashboard = $this->dashboardService->getDashboardData($currentUser);

        return view('pages.administracion.index', [
            'pageTitle' => 'Administración',
            'dashboard' => $dashboard,
        ]);
    }
}