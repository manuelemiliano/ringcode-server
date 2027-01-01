<?php

declare(strict_types=1);

namespace RingCode;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use RingCode\Console\Commands\SeedRingCodeCommand;
use RingCode\Http\Middleware\RingCodeSecurityHeaders;
use RingCode\Jobs\CleanupCallSnapshotsJob;
use RingCode\View\PackageSidebar;

class RingCodeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ringcode.php', 'ringcode');
        $this->registerHorizonSupervisors();

        if ($this->app->runningInConsole()) {
            $this->commands([
                SeedRingCodeCommand::class,
            ]);
        }
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/ringcode.php' => config_path('ringcode.php'),
        ], 'ringcode-config');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ringcode');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->configureTrustedProxies();

        if ($this->app->bound(HttpKernelContract::class)) {
            $kernel = $this->app->make(HttpKernelContract::class);
            $kernel->prependMiddleware(RingCodeSecurityHeaders::class);
        }

        $this->registerRateLimiters();

        ValidateCsrfToken::except(['broadcasting/auth']);

        $rawVisitorCookie = config('ringcode.visitor_blocking.cookie_name', 'ringcode_visitor_id');
        $visitorCookieName = is_string($rawVisitorCookie) && trim($rawVisitorCookie) !== ''
            ? trim($rawVisitorCookie)
            : 'ringcode_visitor_id';
        EncryptCookies::except([$visitorCookieName]);

        require __DIR__.'/../routes/channels.php';

        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }

            Route::prefix('api')
                ->middleware('api')
                ->group(__DIR__.'/../routes/api.php');

            require __DIR__.'/../routes/web.php';

            $routes = Route::getRoutes();
            if ($routes instanceof RouteCollection) {
                $routes->refreshNameLookups();
                $routes->refreshActionLookups();
            }
        });

        Blade::component(PackageSidebar::class, 'backend.sidebar');

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->job(new CleanupCallSnapshotsJob(), 'low')
                ->hourly()
                ->name('ringcode-cleanup-call-snapshots')
                ->onOneServer();
        });
    }

    private function registerHorizonSupervisors(): void
    {
        $rawSupervisors = config('ringcode.horizon.supervisors');
        if (! is_array($rawSupervisors)) {
            return;
        }

        foreach (['production', 'local'] as $env) {
            $envSupervisors = $rawSupervisors[$env] ?? null;
            if (! is_array($envSupervisors) || $envSupervisors === []) {
                continue;
            }

            $configKey = "horizon.environments.{$env}";
            $existing = config($configKey, []);
            if (! is_array($existing)) {
                $existing = [];
            }

            foreach ($envSupervisors as $name => $definition) {
                if (is_string($name) && is_array($definition) && ! array_key_exists($name, $existing)) {
                    $existing[$name] = $definition;
                }
            }

            config()->set($configKey, $existing);
        }
    }

    private function configureTrustedProxies(): void
    {
        $rawTrustedProxies = config('ringcode.http.trusted_proxies');
        if (is_string($rawTrustedProxies) && trim($rawTrustedProxies) !== '') {
            $trimmedProxies = trim($rawTrustedProxies);
            if ($trimmedProxies === '*') {
                TrustProxies::at('*');
            } else {
                $proxiesArray = array_values(array_filter(array_map('trim', explode(',', $trimmedProxies))));
                if ($proxiesArray !== []) {
                    TrustProxies::at($proxiesArray);
                }
            }
        }

        $rawTrustHeaders = config('ringcode.http.trusted_proxy_headers', 'all');
        $trustHeadersMode = is_string($rawTrustHeaders) ? $rawTrustHeaders : 'all';
        TrustProxies::withHeaders(match ($trustHeadersMode) {
            'aws_elb' => Request::HEADER_X_FORWARDED_AWS_ELB,
            'for_only' => Request::HEADER_X_FORWARDED_FOR,
            default => Request::HEADER_X_FORWARDED_FOR |
                Request::HEADER_X_FORWARDED_HOST |
                Request::HEADER_X_FORWARDED_PORT |
                Request::HEADER_X_FORWARDED_PROTO |
                Request::HEADER_X_FORWARDED_PREFIX,
        });
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('ringcode-auth-email', static function (Request $request): Limit {
            $rawLimit = config('ringcode.rate_limits.auth_email_per_minute', 5);
            $maxPerMinute = max(1, is_numeric($rawLimit) ? (int) $rawLimit : 5);
            $email = strtolower(trim($request->string('email')->toString()));
            $key = (string) $request->ip().'|'.$email;

            return Limit::perMinute($maxPerMinute)->by($key);
        });

        RateLimiter::for('ringcode-public', static function (Request $request): Limit {
            $rawLimit = config('ringcode.rate_limits.public_per_minute', 60);
            $maxPerMinute = max(1, is_numeric($rawLimit) ? (int) $rawLimit : 60);

            return Limit::perMinute($maxPerMinute)->by((string) $request->ip());
        });

        RateLimiter::for('ringcode-public-call-initiate', static function (Request $request): Limit {
            $rawLimit = config('ringcode.rate_limits.public_call_initiate_per_minute', 10);
            $maxPerMinute = max(1, is_numeric($rawLimit) ? (int) $rawLimit : 10);
            $qrHash = trim($request->string('qr_hash')->toString());
            if ($qrHash === '') {
                $routeHash = $request->route('qr_hash');
                $qrHash = is_string($routeHash) ? trim($routeHash) : '';
            }

            return Limit::perMinute($maxPerMinute)->by((string) $request->ip().'|'.$qrHash);
        });
    }
}
