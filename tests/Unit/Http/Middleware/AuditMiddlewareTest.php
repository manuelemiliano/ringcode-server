<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Enums\AuditCaptureMode;
use App\Http\Middleware\AuditMiddleware;
use App\Jobs\ProcessAuditLog;
use App\Models\AuditPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditChangeCollector;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\AuditSampler;
use App\Services\Audit\CorrelationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    #[Test]
    public function omite_rutas_get_create_y_edit_y_permisos_no_auditables(): void
    {
        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Admin']);
        $permAud = Permission::create(['slug' => 'items.edit', 'name' => 'Editar', 'module' => 'Items', 'auditable' => true]);
        $permNoAud = Permission::create(['slug' => 'items.view', 'name' => 'Ver', 'module' => 'Items', 'auditable' => false]);
        $role->permissions()->attach([$permAud->id, $permNoAud->id]);
        $user->roles()->attach($role);

        Route::middleware(['web', AuditMiddleware::class, 'can:items.edit'])
            ->get('/test-mw/items/edit', static fn () => response('form'))
            ->name('items.edit');

        Route::middleware(['web', AuditMiddleware::class, 'can:items.view'])
            ->get('/test-mw/items', static fn () => response('list'))
            ->name('items.index');

        $this->actingAs($user)->get('/test-mw/items/edit')->assertOk();
        $this->actingAs($user)->get('/test-mw/items')->assertOk();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function sanitiza_archivos_subidos_detecta_canal_soap_y_limpia_colector_si_hay_excepcion(): void
    {
        AuditPolicy::factory()
            ->forEvent('auditar:api_soap')
            ->captureMode(AuditCaptureMode::FullSanitized)
            ->create();

        Route::middleware(['web', AuditMiddleware::class . ':api_soap'])
            ->post('/test-mw/soap-upload', static fn () => response()->json(['ok' => true]));

        $file = UploadedFile::fake()->create('documento.pdf', 12, 'application/pdf');

        $this->post('/test-mw/soap-upload', [
            'password' => 'secreto',
            'archivo' => $file,
            'nota' => 'prueba',
        ])->assertOk();

        Queue::assertPushed(ProcessAuditLog::class, static function (ProcessAuditLog $job): bool {
            $payload = $job->data['payload'];

            return $job->data['canal'] === 'api_soap'
                && ! array_key_exists('password', $payload)
                && is_array($payload['archivo'])
                && $payload['archivo']['_type'] === 'file_upload'
                && $payload['archivo']['filename'] === 'documento.pdf';
        });

        // Excepción dentro del controlador debe detener y limpiar AuditChangeCollector en finally
        $middleware = new AuditMiddleware(
            app(AuditPolicyResolver::class),
            app(AuditSampler::class),
            app(AuditChangeCollector::class),
            app(CorrelationContext::class),
        );

        try {
            $middleware->handle(\Illuminate\Http\Request::create('/fail', 'POST'), static function (): never {
                throw new \RuntimeException('boom');
            }, 'api_soap');
            $this->fail('Debió propagar RuntimeException');
        } catch (\RuntimeException) {
            $this->assertFalse(app(AuditChangeCollector::class)->isRecording());
        }
    }
}
