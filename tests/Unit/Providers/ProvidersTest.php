<?php

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditChangeCollector;
use App\Services\Audit\AuditPolicyResolver;
use App\Services\Audit\CorrelationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProvidersTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function app_service_provider_registra_servicios_de_auditoria_y_gate_rbac(): void
    {
        // Singleton y Scoped registrados
        $this->assertSame(app(AuditPolicyResolver::class), app(AuditPolicyResolver::class));
        $this->assertSame(app(AuditChangeCollector::class), app(AuditChangeCollector::class));

        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Operador']);
        $perm = Permission::create(['slug' => 'horizon.view', 'name' => 'Ver Horizon', 'module' => 'Sistema']);
        $otherPerm = Permission::create(['slug' => 'reports.export', 'name' => 'Exportar', 'module' => 'Reportes']);

        $this->assertFalse(Gate::forUser($user)->allows('reports.export'));
        $this->assertFalse(Gate::forUser($user)->allows('viewHorizon'));

        $role->permissions()->attach([$perm->id, $otherPerm->id]);
        $user->roles()->attach($role);
        $user->unsetRelation('roles');

        $this->assertTrue(Gate::forUser($user)->allows('reports.export'));
        // HorizonServiceProvider define viewHorizon delegando a can('horizon.view')
        $this->assertTrue(Gate::forUser($user)->allows('viewHorizon'));
    }

    #[Test]
    public function queue_payload_hook_inyecta_correlation_id_cuando_existe_en_contexto(): void
    {
        $ctx = app(CorrelationContext::class);
        $ctx->set('req-provider-queue-01');

        $queue = app('queue')->connection('sync');
        $ref = new \ReflectionMethod($queue, 'createPayloadArray');
        /** @var array<string, mixed> $payload */
        $payload = $ref->invoke($queue, new \App\Jobs\HandleWebhookJob(['ok' => true], 'test.event'), 'default');

        $this->assertSame('req-provider-queue-01', $payload['correlation_id'] ?? null);

        $ctx->clear();
    }
}
