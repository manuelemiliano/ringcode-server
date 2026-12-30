<?php

declare(strict_types=1);

namespace Tests\Feature\RingCode;

use App\Events\RingCode\InvitationReceived;
use App\Jobs\RingCode\SendInvitationNotificationJob;
use App\Mail\RingCode\DoorbellInvitationMail;
use App\Models\Usuario;
use Database\Seeders\RingCodePermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RingCodeDoorbellsAndInvitationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function crud_de_timbres_pausa_y_svg_qr(): void
    {
        $appRole = RingCodePermissionsSeeder::ensureDefaultRole();
        $owner = Usuario::factory()->create(['correo' => 'owner@ringcode.test']);
        $other = Usuario::factory()->create(['correo' => 'other@ringcode.test']);
        $owner->roles()->sync([$appRole->id]);
        $other->roles()->sync([$appRole->id]);

        Sanctum::actingAs($owner);

        // Crear timbre individual con geovalla y estilo QR
        $createRes = $this->postJson('/api/v1/doorbells', [
            'name' => 'Casa Principal',
            'type' => 'individual',
            'asset_category' => 'home',
            'geofence_enabled' => true,
            'lat' => 19.4326077,
            'lng' => -99.1332080,
            'radius_meters' => 80,
            'qr_style_config' => [
                'foreground_color' => '#1e3a8a',
                'background_color' => '#ffffff',
                'size' => 300,
            ],
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('name', 'Casa Principal')
            ->assertJsonPath('role', 'owner')
            ->assertJsonStructure(['uuid', 'qr_hash', 'qr_url', 'qr_svg_url', 'members_count', 'units_count']);

        $uuid = (string) $createRes->json('uuid');

        // Listar con filtro role=owner (array directo en raíz)
        $this->getJson('/api/v1/doorbells?role=owner')
            ->assertOk()
            ->assertJsonCount(1);

        // Detalle y descarga SVG QR
        $this->getJson("/api/v1/doorbells/{$uuid}")
            ->assertOk()
            ->assertJsonPath('radius_meters', 80);

        $svgRes = $this->get("/api/v1/doorbells/{$uuid}/qr");
        $svgRes->assertOk();
        $this->assertStringContainsString('<svg', (string) $svgRes->getContent());

        // Editar timbre (propietario)
        $this->putJson("/api/v1/doorbells/{$uuid}", [
            'name' => 'Casa Principal Norte',
            'radius_meters' => 100,
        ])->assertOk()
            ->assertJsonPath('name', 'Casa Principal Norte');

        // Pausar (preset 2h) y reactivar
        $this->postJson("/api/v1/doorbells/{$uuid}/pause", [
            'duration_preset' => '2h',
            'pause_message' => 'En junta, regresa más tarde.',
        ])->assertOk()
            ->assertJsonPath('is_paused', true)
            ->assertJsonPath('pause_message', 'En junta, regresa más tarde.');

        $this->deleteJson("/api/v1/doorbells/{$uuid}/pause")
            ->assertOk()
            ->assertJsonPath('is_paused', false);

        // Pausar indefinido
        $this->postJson("/api/v1/doorbells/{$uuid}/pause", [
            'duration_preset' => 'indefinite',
            'pause_message' => 'Fuera de la ciudad.',
        ])->assertOk()
            ->assertJsonPath('is_indefinitely_paused', true);

        // Otro usuario sin acceso no puede ver ni editar ni eliminar
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/doorbells/{$uuid}")->assertForbidden();
        $this->putJson("/api/v1/doorbells/{$uuid}", ['name' => 'Hack'])->assertForbidden();
        $this->deleteJson("/api/v1/doorbells/{$uuid}")->assertForbidden();

        // Propietario elimina timbre -> 204
        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/doorbells/{$uuid}")->assertNoContent();
        $this->assertDatabaseMissing('doorbells', ['uuid' => $uuid]);
    }

    #[Test]
    public function gestion_de_condominio_unidades_invitaciones_por_correo_y_codigo_8_digitos(): void
    {
        Queue::fake();
        Mail::fake();
        Event::fake([InvitationReceived::class]);

        $appRole = RingCodePermissionsSeeder::ensureDefaultRole();
        $admin = Usuario::factory()->create(['correo' => 'condo@ringcode.test']);
        $resident101 = Usuario::factory()->create(['correo' => 'depto101@ringcode.test']);
        $memberA = Usuario::factory()->create(['correo' => 'miembro.a@ringcode.test']);
        $memberB = Usuario::factory()->create(['correo' => 'miembro.b@ringcode.test']);
        foreach ([$admin, $resident101, $memberA, $memberB] as $u) {
            $u->roles()->sync([$appRole->id]);
        }

        Sanctum::actingAs($admin);

        // 1. Crear condominio maestro
        $condoUuid = (string) $this->postJson('/api/v1/doorbells', [
            'name' => 'Torre Reforma',
            'type' => 'condominium',
            'asset_category' => 'apartment',
        ])->assertCreated()->json('uuid');

        // 2. Crear unidad interior 101 asignada a resident101
        $unitRes = $this->postJson("/api/v1/doorbells/{$condoUuid}/units", [
            'unit_label' => 'Depto 101',
            'owner_email' => 'depto101@ringcode.test',
        ]);
        $unitRes->assertCreated()
            ->assertJsonPath('unit_label', 'Depto 101')
            ->assertJsonPath('owner_email', 'depto101@ringcode.test');

        $unitUuid = (string) $unitRes->json('unit_uuid');

        $this->getJson("/api/v1/doorbells/{$condoUuid}/units")
            ->assertOk()
            ->assertJsonCount(1);

        // 3. Residente 101 invita a memberA por correo
        Sanctum::actingAs($resident101);
        $inviteRes = $this->postJson("/api/v1/doorbells/{$unitUuid}/members/invite-email", [
            'email' => 'miembro.a@ringcode.test',
        ]);
        $inviteRes->assertCreated();
        $invitationId = (int) $inviteRes->json('id');

        Queue::assertPushedOn('default', SendInvitationNotificationJob::class, static fn (SendInvitationNotificationJob $job): bool => $job->invitationId === $invitationId);

        // Ejecutar el job directamente para verificar broadcast + mail
        (new SendInvitationNotificationJob($invitationId))->handle();
        Event::assertDispatched(InvitationReceived::class, static fn (InvitationReceived $e): bool => $e->inviteeUserId === $memberA->id);
        Mail::assertSent(DoorbellInvitationMail::class);

        // 4. memberA ve invitación y la acepta
        Sanctum::actingAs($memberA);
        $this->getJson('/api/v1/invitations')
            ->assertOk()
            ->assertJsonCount(1);

        $this->postJson("/api/v1/invitations/{$invitationId}/accept")
            ->assertOk()
            ->assertJsonPath('uuid', $unitUuid);

        $this->getJson('/api/v1/doorbells?role=member')
            ->assertOk()
            ->assertJsonCount(1);

        // 5. Residente 101 genera código de 8 dígitos para memberB
        Sanctum::actingAs($resident101);
        $codeRes = $this->postJson("/api/v1/doorbells/{$unitUuid}/members/invite-code");
        $codeRes->assertCreated()
            ->assertJsonStructure(['code', 'expires_at']);
        $code = (string) $codeRes->json('code');
        $this->assertSame(8, strlen($code));

        // 6. memberB canjea código (un solo uso)
        Sanctum::actingAs($memberB);
        $this->postJson('/api/v1/invitations/redeem-code', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('uuid', $unitUuid);

        // Segundo intento de canje debe fallar con 422
        $this->postJson('/api/v1/invitations/redeem-code', ['code' => $code])
            ->assertUnprocessable();

        // 7. Listar miembros y expulsar a memberA; memberB abandona por sí mismo
        Sanctum::actingAs($resident101);
        $this->getJson("/api/v1/doorbells/{$unitUuid}/members")
            ->assertOk()
            ->assertJsonCount(3);

        $this->deleteJson("/api/v1/doorbells/{$unitUuid}/members/{$memberA->id}")
            ->assertNoContent();

        Sanctum::actingAs($memberB);
        $this->deleteJson("/api/v1/doorbells/{$unitUuid}/members/{$memberB->id}")
            ->assertNoContent();

        // 8. Admin desvincula unidad 101
        Sanctum::actingAs($admin);
        $this->deleteJson("/api/v1/doorbells/{$condoUuid}/units/{$unitUuid}")
            ->assertNoContent();
    }
}
