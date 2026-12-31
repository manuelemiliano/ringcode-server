<?php

namespace App\Providers;

use App\Contracts\Auth\CredentialVerifier;
use App\Contracts\FirmaElectronica\FirmaElectronicaContract;
use App\Http\Controllers\PublicController;
use App\Models\ConfiguracionSistema;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Usuario;
use App\Policies\FirmaCertificadoUsuarioPolicy;
use App\Services\Audit\AuditChangeCollector;
use App\Services\Audit\AuditDashboardService;
use App\Services\Audit\AuditDiffCalculator;
use App\Services\Audit\AuditFallbackStorage;
use App\Services\Audit\AuditIntegrityService;
use App\Services\Audit\AuditMongoIndexManager;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditRetentionService;
use App\Services\Audit\AuditSampler;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\CorrelationContext;
use App\Services\FirmaElectronica\FirmaAuthorizationResolver;
use App\Services\FirmaElectronica\FirmaCertificadoUsuarioService;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use App\Services\FirmaElectronica\FirmaElectronicaDiagnosticoService;
use App\Services\FirmaElectronica\FirmaElectronicaManager;
use App\Services\FirmaElectronica\FirmaElectronicaService;
use App\Services\FirmaElectronica\FirmableTargetRegistry;
use App\Services\FirmaElectronica\Storage\FirmaElectronicaStorageService;
use App\Services\FirmaElectronica\Support\X509CertificateParser;
use App\Services\Navigation\UserMenuRegistry;
use App\Services\Organigrama\OrganigramaService;
use App\Services\Routing\PublicSiteRegistry;
use App\Services\Sso\SsoCredentialVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AuditPolicyResolver::class);
        $this->app->singleton(AuditMongoIndexManager::class);
        $this->app->singleton(AuditSanitizer::class);
        $this->app->singleton(AuditSampler::class);
        $this->app->singleton(AuditDiffCalculator::class);
        $this->app->singleton(CorrelationContext::class);
        $this->app->singleton(AuditIntegrityService::class);
        $this->app->singleton(AuditFallbackStorage::class);
        $this->app->singleton(AuditRetentionService::class);
        $this->app->singleton(AuditDashboardService::class);
        $this->app->scoped(AuditChangeCollector::class);

        $this->app->singleton(UserMenuRegistry::class);
        $this->app->alias(UserMenuRegistry::class, 'backend.user-menu');

        $this->app->singleton(PublicSiteRegistry::class);
        $this->app->alias(PublicSiteRegistry::class, 'framework.public-site');

        $this->app->singleton(OrganigramaService::class);
        $this->app->alias(OrganigramaService::class, 'framework.organigrama');

        $this->app->bind(CredentialVerifier::class, SsoCredentialVerifier::class);

        $this->app->singleton(FirmaElectronicaConfigResolver::class);
        $this->app->singleton(FirmaElectronicaStorageService::class);
        $this->app->singleton(X509CertificateParser::class);
        $this->app->singleton(FirmaElectronicaManager::class);
        $this->app->singleton(FirmaElectronicaDiagnosticoService::class);
        $this->app->singleton(FirmaCertificadoUsuarioService::class);
        $this->app->singleton(FirmaAuthorizationResolver::class);
        $this->app->singleton(FirmableTargetRegistry::class);
        $this->app->singleton(FirmaElectronicaService::class);
        $this->app->singleton(FirmaElectronicaContract::class, FirmaElectronicaService::class);
        $this->app->alias(FirmaElectronicaContract::class, 'framework.firma-electronica');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 0. Configurar proxies de confianza (Cloudflare Tunnel / Nginx) desde config()
        // para que funcione incluso con php artisan config:cache y tras cargar .env.
        $rawTrustedProxies = config('app.trusted_proxies');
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

        $rawTrustHeaders = config('app.trusted_proxy_headers', 'all');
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

        // 0b. Forzar esquema HTTPS cuando APP_URL usa https:// (p. ej. detrás de Cloudflare en HTTP)
        $appUrl = config('app.url');
        if (is_string($appUrl) && str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        // 0b. Propagación automática de correlation_id en payloads de colas (Horizon / Redis)
        Queue::createPayloadUsing(static function (): array {
            $correlationId = app(CorrelationContext::class)->current();

            return $correlationId !== null ? ['correlation_id' => $correlationId] : [];
        });

        // 1. UI Composer (Menú lateral)
        try {
            View::composer('*', function ($view) {
                /** @var \Illuminate\View\View $view */
                $view->with('currentRoute', Route::currentRouteName());
            });
        } catch (\Throwable $e) {
            // Silencio intencional durante migraciones/setup
        }

        // 2. CONFIGURACIÓN GLOBAL
        try {
            if (Schema::hasTable('configuracion_sistema')) {
                /** @var array<string, mixed> $globalConfig */
                $globalConfig = Cache::remember('global_site_config', 3600, function () {
                    /** @var \Illuminate\Database\Eloquent\Collection<int, ConfiguracionSistema> $allConfig */
                    $allConfig = ConfiguracionSistema::all();
                    return $allConfig->pluck('valor', 'clave')->toArray();
                });
                View::share('config', $globalConfig);
            } else {
                View::share('config', []);
            }
        } catch (\Throwable $e) {
            View::share('config', []);
        }

        Gate::policy(FirmaElectronicaCertificadoUsuario::class, FirmaCertificadoUsuarioPolicy::class);

        // 3. SEGURIDAD (Gates) - Código Limpio Nivel 8
        Gate::before(function (mixed $user, string $ability) {
            
            // Al verificar la instancia, Larastan sabe automáticamente que $user es App\Models\Usuario
            // y, gracias a tus correcciones anteriores, sabe que tiene el método hasPermission.
            if ($user instanceof \App\Models\Usuario) {
                return $user->hasPermission($ability) ?: null;
            }
            
            return null;
        });

        // 3b. Canales de Broadcasting (autenticación dual gestionada en BroadcastingAuthController)
        if (file_exists(base_path('routes/channels.php'))) {
            require base_path('routes/channels.php');
        }

        // 3c. Rate Limiters de RingCode (Redis / Cache)
        RateLimiter::for('ringcode-auth-email', static function (Request $request): Limit {
            $rawLimit = config('ringcode.rate_limits.auth_email_per_minute', 5);
            $maxPerMinute = max(1, is_numeric($rawLimit) ? (int) $rawLimit : 5);
            $email = strtolower(trim($request->string('email')->toString()));
            $key = $request->ip().'|'.$email;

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

            return Limit::perMinute($maxPerMinute)->by($request->ip().'|'.$qrHash);
        });

        // 4. RUTA PÚBLICA EXTENSIBLE (Fallback diferido tras cargar packages y routes/app.php)
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }

            /** @var PublicSiteRegistry $publicSite */
            $publicSite = $this->app->make(PublicSiteRegistry::class);

            if (! $publicSite->shouldRegisterDefaultRoute() || Route::has('public.index')) {
                return;
            }

            $normalizedUri = ltrim($publicSite->uri(), '/');
            $normalizedUri = $normalizedUri === '' ? '/' : $normalizedUri;

            foreach (Route::getRoutes()->get('GET') as $registeredRoute) {
                if ($registeredRoute->uri() === $normalizedUri) {
                    return;
                }
            }

            Route::middleware($publicSite->resolvedMiddleware())
                ->get($publicSite->uri(), [PublicController::class, 'index'])
                ->name('public.index');

            Route::getRoutes()->refreshNameLookups();
        });
    }
}
