<?php

declare(strict_types=1);

namespace Tests\Unit\View;

use App\Services\Branding\LogoService;
use App\View\Components\Backend\Sidebar;
use App\View\Components\Backend\SidebarToggle;
use App\View\Components\Backend\UserDropdown;
use App\View\Components\Shared\NotificationDropdown;
use App\View\Components\Shared\SearchBox;
use App\View\Components\Shared\ThemeMode;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ViewComponentsTest extends TestCase
{
    #[Test]
    public function sidebar_construye_menu_con_secciones_principales_y_renderiza_vista(): void
    {
        $sidebar = new Sidebar();

        $this->assertIsArray($sidebar->menu);
        $this->assertNotEmpty($sidebar->menu);
        $this->assertIsString($sidebar->currentRoute);

        $titles = array_column($sidebar->menu, 'title');
        $this->assertContains('Dashboard', $titles);
        $this->assertContains('Personal', $titles);
        $this->assertContains('Administración', $titles);

        $dashboardItem = collect($sidebar->menu)->firstWhere('title', 'Dashboard');
        $this->assertIsArray($dashboardItem);
        $this->assertSame('administracion.index', $dashboardItem['route'] ?? null);

        $view = $sidebar->render();
        $this->assertInstanceOf(View::class, $view);
        $this->assertSame('components.backend.sidebar', $view->name());
    }

    #[Test]
    public function rutas_de_parametrizacion_no_activan_el_menu_de_administracion(): void
    {
        $logoService = $this->createMock(LogoService::class);
        $logoService->method('urls')->willReturn(['light' => '/light.svg', 'dark' => '/dark.svg']);
        $this->app->instance(LogoService::class, $logoService);

        $sidebar = new Sidebar();

        $adminItem = collect($sidebar->menu)->firstWhere('title', 'Administración');
        $parametrizacionItem = collect($sidebar->menu)->firstWhere('title', 'Parametrización');

        $this->assertIsArray($adminItem);
        $this->assertIsArray($parametrizacionItem);

        foreach (['admin.parametrizacion.logos.index', 'admin.parametrizacion.login-cover.index'] as $route) {
            $this->assertFalse(
                Str::startsWith($route, $adminItem['active_prefixes']),
                "La ruta {$route} no debería desplegar Administración."
            );
            $this->assertTrue(
                Str::startsWith($route, $parametrizacionItem['active_prefixes']),
                "La ruta {$route} debería desplegar Parametrización."
            );
        }

        // Rutas propias de Administración siguen activándolo
        foreach (['admin.users.index', 'admin.roles.edit', 'admin.backups.index', 'horizon.index', 'architecture.index'] as $route) {
            $this->assertTrue(
                Str::startsWith($route, $adminItem['active_prefixes']),
                "La ruta {$route} debería desplegar Administración."
            );
        }
    }

    #[Test]
    public function componentes_auxiliares_de_backend_y_shared_retornan_sus_vistas(): void
    {
        $map = [
            [new SidebarToggle(), 'components.backend.sidebar-toggle'],
            [new UserDropdown(), 'components.backend.user-dropdown'],
            [new NotificationDropdown(), 'components.shared.notification-dropdown'],
            [new SearchBox(), 'components.shared.search-box'],
            [new ThemeMode(), 'components.shared.theme-mode'],
        ];

        foreach ($map as [$component, $expectedView]) {
            $view = $component->render();
            $this->assertInstanceOf(View::class, $view);
            $this->assertSame($expectedView, $view->name());
        }
    }
}
