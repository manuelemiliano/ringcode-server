<?php

declare(strict_types=1);

namespace RingCode\Tests\Unit;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use RingCode\Http\Controllers\Api\V1\BroadcastingAuthController;
use RingCode\Jobs\CleanupCallSnapshotsJob;
use RingCode\View\PackageSidebar;
use Tests\TestCase;

final class ServiceProviderIntegrationTest extends TestCase
{
    #[Test]
    public function horizon_supervisors_are_injected_without_removing_supervisor_1(): void
    {
        foreach (['production', 'local'] as $env) {
            /** @var array<string, array<string, mixed>> $supervisors */
            $supervisors = config("horizon.environments.{$env}", []);

            self::assertArrayHasKey('supervisor-1', $supervisors, "Falta supervisor-1 en {$env}.");
            self::assertArrayHasKey('ringcode-high-supervisor', $supervisors, "Falta ringcode-high-supervisor en {$env}.");
            self::assertArrayHasKey('ringcode-low-supervisor', $supervisors, "Falta ringcode-low-supervisor en {$env}.");

            self::assertSame(['high'], $supervisors['ringcode-high-supervisor']['queue'] ?? null);
            self::assertSame(['low'], $supervisors['ringcode-low-supervisor']['queue'] ?? null);
        }
    }

    #[Test]
    public function ringcode_rate_limiters_are_registered(): void
    {
        self::assertNotNull(RateLimiter::limiter('ringcode-auth-email'));
        self::assertNotNull(RateLimiter::limiter('ringcode-public'));
        self::assertNotNull(RateLimiter::limiter('ringcode-public-call-initiate'));
    }

    #[Test]
    public function security_headers_set_permissions_policy_for_public_qr_and_default_routes(): void
    {
        $qrResponse = $this->get('/q/test-hash');
        self::assertSame(
            'geolocation=(self), microphone=(self), camera=(self)',
            $qrResponse->headers->get('Permissions-Policy'),
        );

        $defaultResponse = $this->get('/login');
        self::assertSame(
            'geolocation=(), microphone=(), camera=()',
            $defaultResponse->headers->get('Permissions-Policy'),
        );
    }

    #[Test]
    public function security_headers_toggle_hsts_via_ringcode_config(): void
    {
        config()->set('app.hsts_enabled', true);

        config()->set('ringcode.security.hsts_enabled', false);
        $disabledResponse = $this->get('https://localhost/q/test-hash');
        self::assertFalse(
            $disabledResponse->headers->has('Strict-Transport-Security'),
            'HSTS debe eliminarse cuando ringcode.security.hsts_enabled es false.',
        );

        config()->set('ringcode.security.hsts_enabled', true);
        $enabledResponse = $this->get('https://localhost/q/test-hash');
        self::assertTrue(
            $enabledResponse->headers->has('Strict-Transport-Security'),
            'HSTS debe conservarse cuando ringcode.security.hsts_enabled es true.',
        );
    }

    #[Test]
    public function schedule_registers_cleanup_call_snapshots_on_low_queue(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $events = array_values(array_filter(
            $schedule->events(),
            static fn (ScheduledEvent $event): bool => $event->description === 'ringcode-cleanup-call-snapshots',
        ));

        self::assertNotEmpty($events, 'No se encontró el evento programado ringcode-cleanup-call-snapshots.');

        Queue::fake();
        foreach ($events as $event) {
            self::assertInstanceOf(CallbackEvent::class, $event);
            self::assertSame('0 * * * *', $event->expression);
            $event->run($this->app);
        }

        Queue::assertPushedOn('low', CleanupCallSnapshotsJob::class);
    }

    #[Test]
    public function blade_sidebar_component_is_aliased_to_package_sidebar(): void
    {
        $aliases = Blade::getClassComponentAliases();

        self::assertArrayHasKey('backend.sidebar', $aliases);
        self::assertSame(PackageSidebar::class, $aliases['backend.sidebar']);
    }

    #[Test]
    public function broadcasting_auth_route_uses_package_controller_without_csrf_419(): void
    {
        $route = Route::getRoutes()->match(Request::create('/broadcasting/auth', 'POST'));

        self::assertSame(BroadcastingAuthController::class, $route->getActionName());

        $response = $this->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-call.00000000-0000-0000-0000-000000000000',
        ]);

        self::assertNotSame(419, $response->getStatusCode(), 'POST /broadcasting/auth no debe fallar con 419 CSRF.');
        $response->assertForbidden();
    }
}
