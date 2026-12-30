<?php

declare(strict_types=1);

namespace Tests\Unit\Traits;

use App\Enums\AuditCaptureMode;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditChangeCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TracksAuditChangesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function no_registra_cambios_si_el_colector_no_esta_activo(): void
    {
        $collector = app(AuditChangeCollector::class);
        $collector->reset();

        $role = Role::create(['name' => 'Temporal', 'description' => 'Desc']);
        $role->update(['description' => 'Desc 2']);
        $role->delete();

        $this->assertSame([], $collector->flushAndStop());
    }

    #[Test]
    public function captura_ciclo_created_updated_deleted_y_restored_excluyendo_secretos_y_timestamps(): void
    {
        // Precrear catálogo USR_ACTIVO fuera de la ventana de grabación
        \App\Models\Catalogo::firstOrCreate(
            ['catalogo' => 'USR_ACTIVO'],
            ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]
        );

        $collector = app(AuditChangeCollector::class);

        $tracked = $collector->recordDuring(static function (): array {
            $user = Usuario::factory()->create([
                'nombres' => 'Original',
                'password' => 'ClaveInicial#1',
            ]);

            $user->nombres = 'Actualizado';
            $user->password = 'ClaveNueva#2';
            $user->save();

            $user->delete();
            $user->restore();

            return ['user' => $user];
        });

        $changes = $tracked['changes'];
        $this->assertCount(4, $changes);

        $this->assertSame('created', $changes[0]['event']);
        $this->assertArrayNotHasKey('password', $changes[0]['after']);
        $this->assertArrayNotHasKey('remember_token', $changes[0]['after']);

        $this->assertSame('updated', $changes[1]['event']);
        $this->assertSame(['nombres' => 'Original'], $changes[1]['before']);
        $this->assertSame(['nombres' => 'Actualizado'], $changes[1]['after']);
        $this->assertArrayNotHasKey('password', $changes[1]['after']);
        $this->assertArrayNotHasKey('updated_at', $changes[1]['after']);

        $this->assertSame('deleted', $changes[2]['event']);
        $this->assertSame('restored', $changes[3]['event']);
        $this->assertNull($changes[3]['after']['deleted_at']);
    }

    #[Test]
    public function normaliza_enums_fechas_arrays_y_objetos_en_snapshots_de_auditoria(): void
    {
        $role = new class extends Role {
            public function normalizeProxy(mixed $val): mixed
            {
                return $this->normalizeAuditSnapshotValue($val);
            }
        };

        $date = new \DateTimeImmutable('2026-12-01T12:00:00+00:00');
        $stringable = new class {
            public function __toString(): string
            {
                return 'texto-objeto';
            }
        };

        $this->assertNull($role->normalizeProxy(null));
        $this->assertSame(42, $role->normalizeProxy(42));
        $this->assertSame('full_sanitized', $role->normalizeProxy(AuditCaptureMode::FullSanitized));
        $this->assertSame('2026-12-01T12:00:00+00:00', $role->normalizeProxy($date));
        $this->assertSame('texto-objeto', $role->normalizeProxy($stringable));
        $this->assertSame('[non-scalar]', $role->normalizeProxy(new \stdClass()));
        $this->assertSame(['k' => 'metadata_only'], $role->normalizeProxy(['k' => AuditCaptureMode::MetadataOnly]));
    }
}
