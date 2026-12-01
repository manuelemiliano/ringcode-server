<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Services\AdminDashboardService;
use App\Services\FrameworkConfigInspectorService;
use Illuminate\Http\Request;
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
    public function index(?Request $request = null): View
    {
        if ($request !== null && $request->boolean('refresh_audit')) {
            app(FrameworkConfigInspectorService::class)->forgetCache();
        }

        /** @var Usuario|null $currentUser */
        $currentUser = Auth::user();

        $dashboard = $this->dashboardService->getDashboardData($currentUser);

        return view('pages.administracion.index', [
            'pageTitle' => 'Administración',
            'dashboard' => $dashboard,
        ]);
    }
}