<?php

declare(strict_types=1);

namespace RingCode\Tests\Feature;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use RingCode\Database\Seeders\RingCodePermissionsSeeder;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use RingCode\Models\UserDevice;
use Tests\TestCase;

class RingCodeWebPanelAndRoleTest extends TestCase
{
    use RefreshDatabase;

    private const WEB_BYPASS_MIDDLEWARE = [
        CheckActiveSession::class,
        CheckPendingDocuments::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    #[Test]
    public function registro_en_app_asigna_rol_usuario_ringcode_con_todos_sus_permisos_y_sin_permisos_admin(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'nuevo@ringcode.test',
            'password' => 'SecretPass#2026',
            'name' => 'Carlos Ruiz',
        ])->assertCreated();

        $user = Usuario::query()->with('roles.permissions')->where('correo', 'nuevo@ringcode.test')->firstOrFail();

        $this->assertTrue($user->hasRole(RingCodePermissionsSeeder::DEFAULT_ROLE_NAME));

        foreach (array_keys(RingCodePermissionsSeeder::definitions()) as $slug) {
            $this->assertTrue($user->hasPermission($slug), "Falta el permiso {$slug} en el rol por defecto.");
        }

        $this->assertTrue($user->hasPermission('edicion.perfil'));
        $this->assertFalse($user->hasPermission('users.view'));
        $this->assertFalse($user->hasPermission('roles.view'));
        $this->assertFalse($user->hasPermission('system.config'));
    }

    #[Test]
    public function usuario_sin_permisos_ringcode_recibe_403_en_api_y_vistas_web(): void
    {
        RingCodePermissionsSeeder::ensureDefaultRole();
        $userWithoutRole = Usuario::factory()->create(['correo' => 'sinrol@ringcode.test']);

        Sanctum::actingAs($userWithoutRole);
        $this->getJson('/api/v1/doorbells')->assertForbidden();
        $this->postJson('/api/v1/doorbells', ['name' => 'Bloqueado', 'type' => 'individual'])->assertForbidden();
        $this->getJson('/api/v1/invitations')->assertForbidden();
        $this->getJson('/api/v1/calls/ice-servers')->assertForbidden();
        $this->putJson('/api/v1/user/fcm-token', ['device_id' => 'd1', 'fcm_token' => 'tok'])->assertForbidden();

        Auth::shouldUse('web');
        $this->withoutMiddleware(self::WEB_BYPASS_MIDDLEWARE);

        $this->actingAs($userWithoutRole, 'web')
            ->get('/ringcode/timbres')
            ->assertForbidden();

        $this->actingAs($userWithoutRole, 'web')
            ->get('/ringcode/invitaciones')
            ->assertForbidden();

        $this->actingAs($userWithoutRole, 'web')
            ->get('/ringcode/llamadas')
            ->assertForbidden();

        $this->actingAs($userWithoutRole, 'web')
            ->get('/ringcode/dispositivos')
            ->assertForbidden();
    }

    #[Test]
    public function usuario_ringcode_administra_timbres_miembros_invitaciones_llamadas_y_dispositivos_desde_el_panel_web(): void
    {
        $role = RingCodePermissionsSeeder::ensureDefaultRole();
        $owner = Usuario::factory()->create(['correo' => 'webowner@ringcode.test', 'nombres' => 'Laura']);
        $member = Usuario::factory()->create(['correo' => 'webmember@ringcode.test', 'nombres' => 'Mateo']);
        $owner->roles()->sync([$role->id]);
        $member->roles()->sync([$role->id]);

        $this->withoutMiddleware(self::WEB_BYPASS_MIDDLEWARE);

        // 1. Vista Mis Timbres muestra la sección Ring Code en el sidebar
        $this->actingAs($owner)
            ->get('/ringcode/timbres')
            ->assertOk()
            ->assertSee('Ring Code')
            ->assertSee('Mis Timbres')
            ->assertSee('Invitaciones')
            ->assertSee('Bitácora de Llamadas')
            ->assertSee('Mis Dispositivos');

        // 2. Crear condominio desde el panel web
        $this->actingAs($owner)
            ->post('/ringcode/timbres', [
                'name' => 'Torre Central',
                'type' => 'condominium',
                'asset_category' => 'apartment',
                'geofence_enabled' => '1',
                'lat' => '19.432608',
                'lng' => '-99.133209',
                'radius_meters' => '120',
            ])
            ->assertRedirect();

        $doorbell = Doorbell::query()->where('name', 'Torre Central')->firstOrFail();

        // 3. Ver detalle, QR, pausar y reanudar
        $this->actingAs($owner)
            ->get("/ringcode/timbres/{$doorbell->uuid}")
            ->assertOk()
            ->assertSee('Torre Central')
            ->assertSee('Unidades Interiores del Condominio');

        $this->actingAs($owner)
            ->get("/ringcode/timbres/{$doorbell->uuid}/qr")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=utf-8');

        $this->actingAs($owner)
            ->post("/ringcode/timbres/{$doorbell->uuid}/pausa", [
                'duration_preset' => '2h',
                'pause_message' => 'En junta',
            ])
            ->assertRedirect();
        $this->assertTrue($doorbell->fresh()->isPaused());

        $this->actingAs($owner)
            ->delete("/ringcode/timbres/{$doorbell->uuid}/pausa")
            ->assertRedirect();
        $this->assertFalse($doorbell->fresh()->isPaused());

        // 4. Agregar unidad interior, invitar miembro por correo y generar código 8 dígitos
        $this->actingAs($owner)
            ->post("/ringcode/timbres/{$doorbell->uuid}/unidades", [
                'unit_label' => '101-A',
                'owner_email' => 'webmember@ringcode.test',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('doorbells', ['parent_doorbell_id' => $doorbell->id, 'unit_label' => '101-A']);

        $this->actingAs($owner)
            ->post("/ringcode/timbres/{$doorbell->uuid}/miembros/invitar-correo", [
                'email' => 'webmember@ringcode.test',
            ])
            ->assertRedirect();

        $codeRes = $this->actingAs($owner)
            ->post("/ringcode/timbres/{$doorbell->uuid}/miembros/codigo")
            ->assertRedirect()
            ->assertSessionHas('generated_invite_code');

        $inviteCode = (string) $codeRes->getSession()->get('generated_invite_code');
        $this->assertSame(8, strlen($inviteCode));

        // 5. Miembro ve invitaciones y canjea el código desde el panel web
        $this->actingAs($member)
            ->get('/ringcode/invitaciones')
            ->assertOk()
            ->assertSee('Torre Central');

        $this->actingAs($member)
            ->post('/ringcode/invitaciones/canjear', ['code' => $inviteCode])
            ->assertRedirect(route('ringcode.doorbells.show', $doorbell->uuid));

        $this->assertTrue($doorbell->fresh()->hasAccess($member));

        // 6. Bitácora de llamadas y Mis Dispositivos
        CallLog::query()->create([
            'doorbell_id' => $doorbell->id,
            'status' => CallLog::STATUS_ENDED,
            'answered_by_user_id' => $owner->id,
            'started_at' => now()->subMinutes(5),
            'answered_at' => now()->subMinutes(4),
            'ended_at' => now()->subMinutes(2),
        ]);

        $this->actingAs($owner)
            ->get('/ringcode/llamadas')
            ->assertOk()
            ->assertSee('Torre Central');

        $device = UserDevice::query()->create([
            'user_id' => $owner->id,
            'device_id' => 'android-web-test-1',
            'fcm_token' => 'real-fcm-token-string-12345678901234567890',
            'platform' => 'android',
            'last_active_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get('/ringcode/dispositivos')
            ->assertOk()
            ->assertSee('android-web-test-1');

        $this->actingAs($owner)
            ->delete("/ringcode/dispositivos/{$device->id}")
            ->assertRedirect(route('ringcode.devices.index'));

        $this->assertDatabaseMissing('user_devices', ['id' => $device->id]);
    }
}
