<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Routing;

use App\Contracts\PublicHomeHandler;
use App\Services\Routing\PublicSiteRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class PublicSiteRegistryTest extends TestCase
{
    protected function tearDown(): void
    {
        config()->set('framework.public_site.mode', 'default');
        config()->set('framework.public_site.enabled', true);
        app(PublicSiteRegistry::class)->reset();
        parent::tearDown();
    }

    #[Test]
    public function esta_registrado_como_singleton_con_alias_y_registra_ruta_public_index_por_defecto(): void
    {
        $fromClass = app(PublicSiteRegistry::class);
        $fromAlias = app('framework.public-site');

        $this->assertSame($fromClass, $fromAlias);
        $this->assertTrue(Route::has('public.index'));
        $this->assertSame('/', $fromClass->uri());
        $this->assertSame('framework:default', $fromClass->activeTarget()['source']);
    }

    #[Test]
    public function permite_a_un_package_reemplazar_la_respuesta_con_vista_o_callback_o_redireccion(): void
    {
        $registry = app(PublicSiteRegistry::class);

        $registry->useCallback(
            static fn (Request $request): string => 'Hola desde package: ' . $request->path(),
            priority: PublicSiteRegistry::PRIORITY_PACKAGE
        );

        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('Hola desde package: /');

        $registry->redirectToRoute('login', priority: 60);
        $redirect = $this->get('/');
        $redirect->assertRedirect(route('login'));
    }

    #[Test]
    public function resuelve_prioridades_de_forma_determinista_entre_multiples_packages(): void
    {
        $registry = new PublicSiteRegistry(loadFromConfig: false);

        $registry
            ->redirectTo('/package-a', priority: 40, source: 'pkg-a')
            ->redirectTo('/package-b', priority: 70, source: 'pkg-b')
            ->redirectTo('/package-c', priority: 50, source: 'pkg-c');

        $active = $registry->activeTarget();
        $this->assertSame('pkg-b', $active['source']);

        $result = $registry->dispatch(Request::create('/'));
        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertStringEndsWith('/package-b', $result->getTargetUrl());
    }

    #[Test]
    public function despacha_controladores_y_handlers_con_inyeccion_de_dependencias(): void
    {
        $registry = new PublicSiteRegistry(loadFromConfig: false);

        $registry->useController(FakePublicPackageController::class, 'home');
        $controllerResponse = $registry->dispatch(Request::create('/?ref=promo'));
        $this->assertSame('Controller OK: promo', $controllerResponse);

        $registry->useHandler(FakePublicHomeHandler::class, priority: 60);
        $handlerResponse = $registry->dispatch(Request::create('/'));
        $this->assertSame('Handler OK', $handlerResponse);
    }

    #[Test]
    public function respeta_binding_directo_del_contrato_public_home_handler_en_contenedor(): void
    {
        $this->app->bind(PublicHomeHandler::class, FakePublicHomeHandler::class);

        $registry = new PublicSiteRegistry($this->app, loadFromConfig: false);
        $result = $registry->dispatch(Request::create('/'));

        $this->assertSame('Handler OK', $result);
    }

    #[Test]
    public function aplica_configuracion_declarativa_de_framework_public_site(): void
    {
        config()->set('framework.public_site.mode', 'redirect');
        config()->set('framework.public_site.redirect_to', '/portal-clientes');
        config()->set('framework.public_site.redirect_status', 301);
        config()->set('framework.public_site.priority', 100);

        $registry = new PublicSiteRegistry($this->app, loadFromConfig: true);
        // Un package con prioridad 50 no debe sobrescribir la config explícita del host (100)
        $registry->redirectTo('/package-default', priority: 50);

        $result = $registry->dispatch(Request::create('/'));
        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertSame(301, $result->getStatusCode());
        $this->assertStringEndsWith('/portal-clientes', $result->getTargetUrl());
    }

    #[Test]
    public function permite_gestionar_middlewares_uri_y_deshabilitar_ruta_por_defecto(): void
    {
        $registry = new PublicSiteRegistry(loadFromConfig: false);

        $registry
            ->appendMiddleware(['throttle:60,1', 'web'])
            ->setUri('/inicio')
            ->disableDefaultRoute();

        $this->assertSame(['web', 'throttle:60,1'], $registry->resolvedMiddleware());
        $this->assertSame('/inicio', $registry->uri());
        $this->assertFalse($registry->shouldRegisterDefaultRoute());
    }
}

class FakePublicPackageController
{
    public function home(Request $request): string
    {
        $ref = $request->query('ref', 'none');

        return 'Controller OK: ' . (is_string($ref) ? $ref : 'none');
    }
}

class FakePublicHomeHandler implements PublicHomeHandler
{
    public function handle(Request $request): Response|View|string
    {
        return 'Handler OK';
    }
}
