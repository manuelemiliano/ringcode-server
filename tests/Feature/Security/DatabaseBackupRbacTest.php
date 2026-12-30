<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DatabaseBackupRbacTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function un_usuario_sin_permiso_no_puede_consultar_respaldos(): void
    {
        $user = Usuario::factory()->create();

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->get(route('admin.backups.index'));

        $response->assertForbidden();
    }

    #[Test]
    public function un_usuario_sin_permiso_no_puede_crear_respaldos(): void
    {
        $user = Usuario::factory()->create();

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->post(route('admin.backups.store'), ['full' => true]);

        $response->assertForbidden();
    }

    #[Test]
    public function un_usuario_sin_permiso_no_puede_restaurar_respaldos(): void
    {
        $user = Usuario::factory()->create();

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->post(route('admin.backups.restore', ['backup' => '00000000-0000-4000-8000-000000000000']), [
                'confirmation' => 'RESTORE',
            ]);

        $response->assertForbidden();
    }

    #[Test]
    public function un_usuario_sin_permiso_no_puede_validar_integridad(): void
    {
        $user = Usuario::factory()->create();

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->postJson(route('admin.backups.preflight', ['backup' => '00000000-0000-4000-8000-000000000000']));

        $response->assertForbidden();
    }

    #[Test]
    public function un_usuario_sin_permiso_no_puede_eliminar_respaldos(): void
    {
        $user = Usuario::factory()->create();

        $response = $this->actingAs($user)
            ->withoutMiddleware([CheckActiveSession::class, CheckPendingDocuments::class])
            ->delete(route('admin.backups.destroy', ['backup' => '00000000-0000-4000-8000-000000000000']));

        $response->assertForbidden();
    }
}
