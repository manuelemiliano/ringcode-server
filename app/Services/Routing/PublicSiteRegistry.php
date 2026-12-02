<?php

declare(strict_types=1);

namespace App\Services\Routing;

use App\Contracts\PublicHomeHandler;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View as ViewFacade;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registro extensible para la ruta principal del sitio público (`public.index`).
 *
 * Permite a packages de terceros y a la aplicación host controlar qué responde en `GET /`
 * (controlador, vista, redirección, handler o callback), añadir middlewares o deshabilitar
 * el registro automático de la ruta base para declarar su propia `Route::get('/')`,
 * manteniendo inalterable `routes/framework.php` y conservando compatibilidad total con
 * `php artisan route:cache`.
 *
 * @phpstan-type TargetCandidate array{
 *     type: 'view'|'controller'|'handler'|'redirect'|'redirect_route'|'callback',
 *     priority: int,
 *     seq: int,
 *     source: string,
 *     view?: string,
 *     data?: array<string, mixed>|Closure(Request): array<string, mixed>,
 *     controller?: class-string,
 *     method?: string,
 *     handler?: class-string<PublicHomeHandler>|PublicHomeHandler,
 *     url?: string,
 *     route?: string,
 *     route_params?: array<string, mixed>,
 *     status?: int,
 *     callback?: Closure(Request): (Response|View|string)
 * }
 */
class PublicSiteRegistry
{
    public const PRIORITY_FRAMEWORK = 0;
    public const PRIORITY_PACKAGE = 50;
    public const PRIORITY_HOST = 100;

    private Container $container;

    private bool $defaultRouteEnabled = true;

    private string $uri = '/';

    /** @var array<int, string> */
    private array $middleware = ['web'];

    /** @var array<int, TargetCandidate> */
    private array $candidates = [];

    private int $sequence = 0;

    public function __construct(?Container $container = null, bool $loadFromConfig = true)
    {
        $this->container = $container ?? app();
        $this->reset($loadFromConfig);
    }

    /**
     * Reinicia el registro a su estado inicial (útil en pruebas y procesos persistentes).
     */
    public function reset(bool $loadFromConfig = true): self
    {
        $this->defaultRouteEnabled = true;
        $this->uri = '/';
        $this->middleware = ['web'];
        $this->candidates = [];
        $this->sequence = 0;

        // Candidato base del framework (prioridad 0, siempre cedible a packages)
        $this->registerCandidate([
            'type' => 'view',
            'view' => 'pages.public.index',
            'data' => ['pageTitle' => 'Site'],
            'priority' => self::PRIORITY_FRAMEWORK,
            'source' => 'framework:default',
        ]);

        if ($loadFromConfig) {
            $this->applyConfig();
        }

        return $this;
    }

    /**
     * Deshabilita el registro automático de la ruta base `public.index`.
     *
     * Útil cuando un package o la aplicación host declara su propia `Route::get('/')`
     * o cuando la solución no requiere sitio público.
     */
    public function disableDefaultRoute(): self
    {
        $this->defaultRouteEnabled = false;

        return $this;
    }

    /**
     * Habilita el registro automático de la ruta base `public.index`.
     */
    public function enableDefaultRoute(): self
    {
        $this->defaultRouteEnabled = true;

        return $this;
    }

    public function shouldRegisterDefaultRoute(): bool
    {
        return $this->defaultRouteEnabled;
    }

    /**
     * Cambia la URI sobre la cual se registrará la ruta pública base (por defecto `/`).
     */
    public function setUri(string $uri): self
    {
        $trimmed = trim($uri);
        $this->uri = $trimmed === '' ? '/' : $trimmed;

        return $this;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    /**
     * Reemplaza la lista completa de middlewares de la ruta pública base.
     *
     * @param string|array<int, string> $middleware
     */
    public function middleware(string|array $middleware): self
    {
        $list = is_array($middleware) ? $middleware : [$middleware];
        $this->middleware = array_values(array_unique(array_filter(
            $list,
            static fn (string $m): bool => $m !== ''
        )));

        return $this;
    }

    /**
     * Agrega uno o más middlewares adicionales a la ruta pública base sin perder los existentes.
     *
     * @param string|array<int, string> $middleware
     */
    public function appendMiddleware(string|array $middleware): self
    {
        $extra = is_array($middleware) ? $middleware : [$middleware];
        $this->middleware = array_values(array_unique(array_merge(
            $this->middleware,
            array_filter($extra, static fn (string $m): bool => $m !== '')
        )));

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function resolvedMiddleware(): array
    {
        return $this->middleware;
    }

    /**
     * Configura una vista Blade como respuesta de la ruta pública.
     *
     * @param array<string, mixed>|Closure(Request): array<string, mixed> $data
     */
    public function useView(
        string $view,
        array|Closure $data = [],
        int $priority = self::PRIORITY_PACKAGE,
        string $source = 'package:view',
    ): self {
        return $this->registerCandidate([
            'type' => 'view',
            'view' => $view,
            'data' => $data,
            'priority' => $priority,
            'source' => $source,
        ]);
    }

    /**
     * Configura un controlador y método como respuesta de la ruta pública (con inyección DI completa).
     *
     * @param class-string $controller
     */
    public function useController(
        string $controller,
        string $method = '__invoke',
        int $priority = self::PRIORITY_PACKAGE,
        string $source = 'package:controller',
    ): self {
        return $this->registerCandidate([
            'type' => 'controller',
            'controller' => $controller,
            'method' => $method,
            'priority' => $priority,
            'source' => $source,
        ]);
    }

    /**
     * Configura una clase o instancia que implemente PublicHomeHandler.
     *
     * @param class-string<PublicHomeHandler>|PublicHomeHandler $handler
     */
    public function useHandler(
        string|PublicHomeHandler $handler,
        int $priority = self::PRIORITY_PACKAGE,
        string $source = 'package:handler',
    ): self {
        return $this->registerCandidate([
            'type' => 'handler',
            'handler' => $handler,
            'priority' => $priority,
            'source' => $source,
        ]);
    }

    /**
     * Configura una redirección a una URL relativa o absoluta.
     */
    public function redirectTo(
        string $url,
        int $status = 302,
        int $priority = self::PRIORITY_PACKAGE,
        string $source = 'package:redirect',
    ): self {
        return $this->registerCandidate([
            'type' => 'redirect',
            'url' => $url,
            'status' => $status,
            'priority' => $priority,
            'source' => $source,
        ]);
    }

    /**
     * Configura una redirección a una ruta nombrada de Laravel.
     *
     * @param array<string, mixed> $params
     */
    public function redirectToRoute(
        string $route,
        array $params = [],
        int $status = 302,
        int $priority = self::PRIORITY_PACKAGE,
        string $source = 'package:redirect_route',
    ): self {
        return $this->registerCandidate([
            'type' => 'redirect_route',
            'route' => $route,
            'route_params' => $params,
            'status' => $status,
            'priority' => $priority,
            'source' => $source,
        ]);
    }

    /**
     * Configura un Closure como respuesta (compatible con `route:cache` porque la ruta
     * siempre apunta a PublicController::index).
     *
     * @param Closure(Request): (Response|View|string) $callback
     */
    public function useCallback(
        Closure $callback,
        int $priority = self::PRIORITY_PACKAGE,
        string $source = 'package:callback',
    ): self {
        return $this->registerCandidate([
            'type' => 'callback',
            'callback' => $callback,
            'priority' => $priority,
            'source' => $source,
        ]);
    }

    /**
     * Devuelve el candidato ganador según prioridad (mayor prioridad gana;
     * en empate, gana el último registrado).
     *
     * @return TargetCandidate
     */
    public function activeTarget(): array
    {
        $sorted = $this->candidates;
        usort($sorted, static function (array $a, array $b): int {
            return ($b['priority'] <=> $a['priority']) ?: ($b['seq'] <=> $a['seq']);
        });

        return $sorted[0];
    }

    /**
     * Ejecuta el objetivo activo para responder la petición de la ruta pública.
     */
    public function dispatch(Request $request): Response|View|string
    {
        // Si un package vinculó directamente el contrato PublicHomeHandler en el contenedor
        // y no hay un candidato con mayor prioridad que el framework base, lo respetamos.
        $target = $this->activeTarget();
        if (
            $target['priority'] <= self::PRIORITY_FRAMEWORK
            && $this->container->bound(PublicHomeHandler::class)
        ) {
            return $this->container->make(PublicHomeHandler::class)->handle($request);
        }

        return match ($target['type']) {
            'view' => $this->dispatchView($target, $request),
            'controller' => $this->dispatchController($target, $request),
            'handler' => $this->dispatchHandler($target, $request),
            'redirect' => Redirect::to($target['url'] ?? '/', $target['status'] ?? 302),
            'redirect_route' => $this->dispatchRedirectRoute($target),
            'callback' => $this->dispatchCallback($target, $request),
        };
    }

    /**
     * Aplica la configuración declarativa definida en `config/framework.php`.
     */
    private function applyConfig(): void
    {
        $enabled = config('framework.public_site.enabled', true);
        if (is_bool($enabled)) {
            $this->defaultRouteEnabled = $enabled;
        }

        $uri = config('framework.public_site.uri', '/');
        if (is_string($uri) && trim($uri) !== '') {
            $this->uri = trim($uri);
        }

        $middleware = config('framework.public_site.middleware', ['web']);
        if (is_array($middleware)) {
            /** @var array<int, string> $filtered */
            $filtered = array_values(array_filter($middleware, static fn (mixed $m): bool => is_string($m) && $m !== ''));
            if ($filtered !== []) {
                $this->middleware = $filtered;
            }
        }

        $mode = config('framework.public_site.mode', 'default');
        $mode = is_string($mode) ? $mode : 'default';

        $priorityConfig = config('framework.public_site.priority', self::PRIORITY_HOST);
        $priority = is_numeric($priorityConfig) ? (int) $priorityConfig : self::PRIORITY_HOST;

        $statusConfig = config('framework.public_site.redirect_status', 302);
        $status = is_numeric($statusConfig) ? (int) $statusConfig : 302;

        if ($mode === 'view') {
            $view = config('framework.public_site.view', 'pages.public.index');
            $viewData = config('framework.public_site.view_data', []);
            if (is_string($view) && $view !== '') {
                /** @var array<string, mixed> $safeData */
                $safeData = is_array($viewData) ? $viewData : [];
                $this->useView($view, $safeData, $priority, 'config:view');
            }
        } elseif ($mode === 'redirect') {
            $url = config('framework.public_site.redirect_to');
            if (is_string($url) && $url !== '') {
                $this->redirectTo($url, $status, $priority, 'config:redirect');
            }
        } elseif ($mode === 'redirect_route') {
            $route = config('framework.public_site.redirect_route');
            if (is_string($route) && $route !== '') {
                $this->redirectToRoute($route, [], $status, $priority, 'config:redirect_route');
            }
        } elseif ($mode === 'controller') {
            $controller = config('framework.public_site.controller');
            $method = config('framework.public_site.controller_method', 'index');
            if (is_string($controller) && class_exists($controller)) {
                $methodName = is_string($method) && $method !== '' ? $method : '__invoke';
                $this->useController($controller, $methodName, $priority, 'config:controller');
            }
        } elseif ($mode === 'handler') {
            $handler = config('framework.public_site.handler');
            if (is_string($handler) && class_exists($handler) && is_subclass_of($handler, PublicHomeHandler::class)) {
                $this->useHandler($handler, $priority, 'config:handler');
            }
        }
    }

    /**
     * @param array{
     *     type: 'view'|'controller'|'handler'|'redirect'|'redirect_route'|'callback',
     *     priority: int,
     *     source: string,
     *     view?: string,
     *     data?: array<string, mixed>|Closure(Request): array<string, mixed>,
     *     controller?: class-string,
     *     method?: string,
     *     handler?: class-string<PublicHomeHandler>|PublicHomeHandler,
     *     url?: string,
     *     route?: string,
     *     route_params?: array<string, mixed>,
     *     status?: int,
     *     callback?: Closure(Request): (Response|View|string)
     * } $candidate
     */
    private function registerCandidate(array $candidate): self
    {
        $candidate['seq'] = ++$this->sequence;
        $this->candidates[] = $candidate;

        return $this;
    }

    /**
     * @param TargetCandidate $target
     */
    private function dispatchView(array $target, Request $request): View
    {
        $viewName = $target['view'] ?? 'pages.public.index';
        $rawData = $target['data'] ?? [];
        $data = $rawData instanceof Closure ? $rawData($request) : $rawData;

        return ViewFacade::make($viewName, $data);
    }

    /**
     * @param TargetCandidate $target
     */
    private function dispatchController(array $target, Request $request): Response|View|string
    {
        $controllerClass = $target['controller'] ?? null;
        $method = $target['method'] ?? '__invoke';

        if ($controllerClass === null || ! class_exists($controllerClass)) {
            throw new InvalidArgumentException('Controlador público no configurado o inexistente.');
        }

        $callable = $method === '__invoke'
            ? $controllerClass
            : $controllerClass . '@' . $method;

        $result = $this->container->call($callable, ['request' => $request]);

        if ($result instanceof Response || $result instanceof View || is_string($result)) {
            return $result;
        }

        throw new InvalidArgumentException(sprintf(
            'El controlador público %s::%s debe retornar Response, View o string.',
            $controllerClass,
            $method
        ));
    }

    /**
     * @param TargetCandidate $target
     */
    private function dispatchHandler(array $target, Request $request): Response|View|string
    {
        $handlerDef = $target['handler'] ?? null;
        if ($handlerDef === null) {
            throw new InvalidArgumentException('PublicHomeHandler no configurado.');
        }

        $handler = $handlerDef instanceof PublicHomeHandler
            ? $handlerDef
            : $this->container->make($handlerDef);

        if (! $handler instanceof PublicHomeHandler) {
            throw new InvalidArgumentException(sprintf(
                'La clase registrada debe implementar %s.',
                PublicHomeHandler::class
            ));
        }

        return $handler->handle($request);
    }

    /**
     * @param TargetCandidate $target
     */
    private function dispatchRedirectRoute(array $target): Response
    {
        $routeName = $target['route'] ?? '';
        $params = $target['route_params'] ?? [];
        $status = $target['status'] ?? 302;

        if ($routeName !== '' && Route::has($routeName)) {
            return Redirect::route($routeName, $params, $status);
        }

        return Redirect::to('/', $status);
    }

    /**
     * @param TargetCandidate $target
     */
    private function dispatchCallback(array $target, Request $request): Response|View|string
    {
        $callback = $target['callback'] ?? null;
        if (! $callback instanceof Closure) {
            throw new InvalidArgumentException('Callback público no configurado.');
        }

        return $callback($request);
    }
}
