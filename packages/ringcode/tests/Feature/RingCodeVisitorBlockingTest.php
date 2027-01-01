<?php

declare(strict_types=1);

namespace RingCode\Tests\Feature;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use RingCode\Database\Seeders\RingCodePermissionsSeeder;
use RingCode\Events\CallCancelled;
use RingCode\Events\CallEnded;
use RingCode\Events\CallIncoming;
use RingCode\Jobs\SendCallCancelledFcmJob;
use RingCode\Jobs\SendIncomingCallFcmJob;
use RingCode\Models\BlockedCaller;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use RingCode\Models\DoorbellMember;
use Tests\TestCase;

class RingCodeVisitorBlockingTest extends TestCase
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
        Storage::fake('local');
        config()->set('ringcode.snapshots.disk', 'local');
        config()->set('ringcode.visitor_blocking.fingerprint_ttl_days', 30);
        config()->set('ringcode.visitor_blocking.blocked_subnet_max_attempts', 2);
        config()->set('ringcode.visitor_blocking.blocked_subnet_decay_minutes', 15);
    }

    #[Test]
    public function vistas_publicas_qr_emiten_visitor_device_id_persistente_y_llamada_incluye_caller_id_en_reverb_y_fcm(): void
    {
        Queue::fake();
        Event::fake([CallIncoming::class]);

        $role = RingCodePermissionsSeeder::ensureDefaultRole();
        $owner = Usuario::factory()->create(['correo' => 'owner.block@ringcode.test']);
        $owner->roles()->sync([$role->id]);

        $doorbell = Doorbell::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Puerta Principal',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'home',
        ]);

        // 1. GET /q/{qr_hash} entrega cookie sin cifrar y script híbrido
        $webRes = $this->get("/q/{$doorbell->qr_hash}");
        $webRes->assertOk()
            ->assertPlainCookie('ringcode_visitor_id')
            ->assertSee('ringcode_visitor_device_id', false)
            ->assertSee('computeBrowserFingerprint', false);

        // 2. GET /api/v1/public/qr/{qr_hash} devuelve visitor_device_id y cookie sin cifrar
        $qrRes = $this->getJson("/api/v1/public/qr/{$doorbell->qr_hash}");
        $qrRes->assertOk()
            ->assertJsonStructure(['visitor_device_id']);

        $visitorDeviceId = (string) $qrRes->json('visitor_device_id');
        $this->assertTrue(Str::isUuid($visitorDeviceId));
        $qrRes->assertPlainCookie('ringcode_visitor_id', $visitorDeviceId);

        // 3. Iniciar llamada con identidad híbrida
        $fingerprint = hash('sha256', 'chrome-android-pixel-9-fp');
        $initRes = $this->postJson('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'visitor_device_id' => $visitorDeviceId,
            'visitor_fingerprint' => $fingerprint,
            'caller_label' => 'Repartidor Express',
        ]);

        $initRes->assertCreated()
            ->assertPlainCookie('ringcode_visitor_id', $visitorDeviceId)
            ->assertJsonPath('visitor_device_id', $visitorDeviceId)
            ->assertJsonPath('caller_id', $visitorDeviceId);

        $callUuid = (string) $initRes->json('call_uuid');

        $this->assertDatabaseHas('call_logs', [
            'uuid' => $callUuid,
            'visitor_device_id' => $visitorDeviceId,
            'visitor_fingerprint' => $fingerprint,
            'caller_label' => 'Repartidor Express',
        ]);

        Event::assertDispatched(CallIncoming::class, static function (CallIncoming $event) use ($visitorDeviceId, $fingerprint): bool {
            return ($event->payload['caller_id'] ?? null) === $visitorDeviceId
                && ($event->payload['caller_label'] ?? null) === 'Repartidor Express'
                && ($event->payload['visitor_fingerprint'] ?? null) === $fingerprint;
        });

        Queue::assertPushedOn('high', SendIncomingCallFcmJob::class, static function (SendIncomingCallFcmJob $job) use ($visitorDeviceId, $fingerprint): bool {
            return ($job->payload['caller_id'] ?? null) === $visitorDeviceId
                && ($job->payload['caller_label'] ?? null) === 'Repartidor Express'
                && ($job->payload['visitor_fingerprint'] ?? null) === $fingerprint;
        });

        // 4. GET /api/v1/doorbells/{uuid}/logs expone caller_id, caller_label e is_blocked=false
        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/doorbells/{$doorbell->uuid}/logs")
            ->assertOk()
            ->assertJsonPath('data.0.call_uuid', $callUuid)
            ->assertJsonPath('data.0.caller_id', $visitorDeviceId)
            ->assertJsonPath('data.0.caller_label', 'Repartidor Express')
            ->assertJsonPath('data.0.is_blocked', false);
    }

    #[Test]
    public function bloqueo_en_servidor_cancela_llamada_activa_rechaza_403_sin_fcm_ni_snapshot_y_resiste_modo_incognito(): void
    {
        Queue::fake();
        Event::fake([CallIncoming::class, CallCancelled::class, CallEnded::class]);

        $role = RingCodePermissionsSeeder::ensureDefaultRole();
        $owner = Usuario::factory()->create(['correo' => 'owner.hybrid@ringcode.test']);
        $member = Usuario::factory()->create(['correo' => 'member.hybrid@ringcode.test']);
        $neighbor = Usuario::factory()->create(['correo' => 'neighbor.hybrid@ringcode.test']);
        foreach ([$owner, $member, $neighbor] as $u) {
            $u->roles()->sync([$role->id]);
        }

        $doorbell = Doorbell::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Casa Principal',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'home',
        ]);
        DoorbellMember::query()->create([
            'doorbell_id' => $doorbell->id,
            'user_id' => $member->id,
            'role' => DoorbellMember::ROLE_MEMBER,
            'created_at' => now(),
        ]);

        $neighborDoorbell = Doorbell::query()->create([
            'owner_id' => $neighbor->id,
            'name' => 'Casa Vecino',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'home',
        ]);

        $visitorId = (string) Str::uuid();
        $fingerprint = hash('sha256', 'safari-ios-device-fp-001');

        // 1. El visitante timbra por primera vez
        $firstCall = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
            ->postJson('/api/v1/public/calls/initiate', [
                'qr_hash' => $doorbell->qr_hash,
                'visitor_device_id' => $visitorId,
                'visitor_fingerprint' => $fingerprint,
            ])
            ->assertCreated();

        $firstCallUuid = (string) $firstCall->json('call_uuid');

        // 2. El miembro bloquea al visitante enviando únicamente call_uuid (o caller_id)
        Sanctum::actingAs($member);
        $blockRes = $this->postJson("/api/v1/doorbells/{$doorbell->uuid}/blocked-callers", [
            'call_uuid' => $firstCallUuid,
            'reason' => 'Timbrado molesto repetido',
        ]);

        $blockRes->assertCreated()
            ->assertJsonPath('doorbell_uuid', $doorbell->uuid)
            ->assertJsonPath('caller_id', $visitorId)
            ->assertJsonPath('fingerprint_hash', $fingerprint)
            ->assertJsonPath('is_active', true);

        $blockId = (int) $blockRes->json('id');

        // La llamada activa debe haberse cancelado automáticamente para todos los residentes
        $this->assertDatabaseHas('call_logs', [
            'uuid' => $firstCallUuid,
            'status' => CallLog::STATUS_ENDED,
        ]);
        Event::assertDispatched(CallEnded::class, static fn (CallEnded $e): bool => $e->callUuid === $firstCallUuid && $e->reason === 'caller_blocked');
        Event::assertDispatched(CallCancelled::class, static fn (CallCancelled $e): bool => $e->callUuid === $firstCallUuid && $e->reason === 'caller_blocked');
        Queue::assertPushedOn('high', SendCallCancelledFcmJob::class, static fn (SendCallCancelledFcmJob $job): bool => $job->callUuid === $firstCallUuid && $job->reason === 'caller_blocked');

        // 3. El historial ahora marca is_blocked=true
        $this->getJson("/api/v1/doorbells/{$doorbell->uuid}/logs")
            ->assertOk()
            ->assertJsonPath('data.0.is_blocked', true);

        // Reiniciar fakes para verificar que NO se dispara nada al reintentar
        Queue::fake();
        Event::fake([CallIncoming::class]);
        $callCountBefore = CallLog::query()->count();

        // 4. Reintento con mismo caller_id vía /api/v1/public/calls/initiate -> 403 SIN snapshot, SIN CallLog, SIN FCM/Reverb
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
            ->post('/api/v1/public/calls/initiate', [
                'qr_hash' => $doorbell->qr_hash,
                'visitor_device_id' => $visitorId,
                'snapshot' => UploadedFile::fake()->image('blocked.jpg', 200, 200),
            ], ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertJsonPath('error', 'visitor_blocked');

        // 5. Reintento vía ruta alias POST /api/v1/public/qr/{qr_hash}/call -> 403
        $this->postJson("/api/v1/public/qr/{$doorbell->qr_hash}/call", [
            'visitor_device_id' => $visitorId,
        ])
            ->assertForbidden()
            ->assertJsonPath('error', 'visitor_blocked');

        // 6. Evasión en modo incógnito (nuevo visitor_device_id, misma huella) -> 403 por (fingerprint_hash + timbre)
        $incognitoVisitorId = (string) Str::uuid();
        $this->postJson('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'visitor_device_id' => $incognitoVisitorId,
            'visitor_fingerprint' => $fingerprint,
        ])
            ->assertForbidden()
            ->assertJsonPath('error', 'visitor_blocked');

        $this->assertSame($callCountBefore, CallLog::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('ringcode/snapshots'));
        Event::assertNotDispatched(CallIncoming::class);
        Queue::assertNotPushed(SendIncomingCallFcmJob::class);

        // El contador de intentos bloqueados debe haber subido a 3
        $this->assertDatabaseHas('blocked_callers', [
            'id' => $blockId,
            'blocked_attempts_count' => 3,
        ]);

        // 7. El mismo fingerprint SÍ puede timbrar en el timbre de otro vecino (no afecta a vecinos)
        $this->postJson('/api/v1/public/calls/initiate', [
            'qr_hash' => $neighborDoorbell->qr_hash,
            'visitor_device_id' => $incognitoVisitorId,
            'visitor_fingerprint' => $fingerprint,
        ])->assertCreated();

        // 8. Expirar solo la huella: modo incógnito puede volver a timbrar, pero el visitor_device_id original sigue bloqueado
        BlockedCaller::query()->whereKey($blockId)->update([
            'fingerprint_expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'visitor_device_id' => $visitorId,
            'visitor_fingerprint' => $fingerprint,
        ])->assertForbidden();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.90'])
            ->postJson('/api/v1/public/calls/initiate', [
                'qr_hash' => $doorbell->qr_hash,
                'visitor_device_id' => (string) Str::uuid(),
                'visitor_fingerprint' => $fingerprint,
            ])->assertCreated();

        // 9. Desbloquear -> el visitante original vuelve a poder timbrar
        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/doorbells/{$doorbell->uuid}/blocked-callers/{$blockId}")
            ->assertNoContent();

        $this->postJson('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'visitor_device_id' => $visitorId,
            'visitor_fingerprint' => $fingerprint,
        ])->assertCreated();
    }

    #[Test]
    public function defensa_por_subred_limita_intentos_desde_la_misma_red_y_condominio_hereda_bloqueo_a_unidades(): void
    {
        Queue::fake();
        Event::fake([CallIncoming::class, CallCancelled::class, CallEnded::class]);
        RateLimiter::clear('ringcode-public-call-initiate');

        $role = RingCodePermissionsSeeder::ensureDefaultRole();
        $admin = Usuario::factory()->create(['correo' => 'admin.condo.blk@ringcode.test']);
        $resident = Usuario::factory()->create(['correo' => 'res.condo.blk@ringcode.test']);
        $admin->roles()->sync([$role->id]);
        $resident->roles()->sync([$role->id]);

        $condo = Doorbell::query()->create([
            'owner_id' => $admin->id,
            'name' => 'Condominio Sur',
            'type' => Doorbell::TYPE_CONDOMINIUM,
            'asset_category' => 'apartment',
        ]);
        $unit = Doorbell::query()->create([
            'owner_id' => $resident->id,
            'parent_doorbell_id' => $condo->id,
            'unit_label' => '401',
            'name' => 'Condominio Sur - 401',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'apartment',
        ]);

        // Visitante desde 198.51.100.10 timbra a la unidad 401
        $badVisitorId = (string) Str::uuid();
        $callRes = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->postJson('/api/v1/public/calls/initiate', [
                'qr_hash' => $condo->qr_hash,
                'unit_uuid' => $unit->uuid,
                'visitor_device_id' => $badVisitorId,
                'visitor_fingerprint' => hash('sha256', 'bad-fp'),
            ])
            ->assertCreated();

        // Residente bloquea al visitante en la unidad 401 (con ip_subnet_hash heredado del CallLog)
        Sanctum::actingAs($resident);
        $this->postJson('/api/v1/blocked-callers', [
            'call_uuid' => (string) $callRes->json('call_uuid'),
        ])->assertCreated();

        // Otro dispositivo en la MISMA subred /24 (198.51.100.77) con distinto ID y huella:
        // Permite 2 intentos (config blocked_subnet_max_attempts=2) y el 3ro recibe 429 Too Many Requests
        for ($i = 1; $i <= 2; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
                ->postJson('/api/v1/public/calls/initiate', [
                    'qr_hash' => $condo->qr_hash,
                    'unit_uuid' => $unit->uuid,
                    'visitor_device_id' => (string) Str::uuid(),
                    'visitor_fingerprint' => hash('sha256', "other-fp-{$i}"),
                ])
                ->assertCreated();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->postJson('/api/v1/public/calls/initiate', [
                'qr_hash' => $condo->qr_hash,
                'unit_uuid' => $unit->uuid,
                'visitor_device_id' => (string) Str::uuid(),
                'visitor_fingerprint' => hash('sha256', 'other-fp-3'),
            ])
            ->assertStatus(429)
            ->assertJsonPath('error', 'visitor_rate_limited')
            ->assertHeader('Retry-After');

        // Un dispositivo desde OTRA subred (203.0.113.55) no se ve afectado
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->postJson('/api/v1/public/calls/initiate', [
                'qr_hash' => $condo->qr_hash,
                'unit_uuid' => $unit->uuid,
                'visitor_device_id' => (string) Str::uuid(),
                'visitor_fingerprint' => hash('sha256', 'clean-subnet-fp'),
            ])
            ->assertCreated();

        // Bloqueo a nivel condominio maestro también protege a las unidades interiores
        $condoBlockedId = (string) Str::uuid();
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/doorbells/{$condo->uuid}/blocked-callers", [
            'caller_id' => $condoBlockedId,
            'caller_label' => 'Vendedor no autorizado',
        ])->assertCreated();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.88'])
            ->postJson('/api/v1/public/calls/initiate', [
                'qr_hash' => $condo->qr_hash,
                'unit_uuid' => $unit->uuid,
                'visitor_device_id' => $condoBlockedId,
            ])
            ->assertForbidden()
            ->assertJsonPath('error', 'visitor_blocked');
    }

    #[Test]
    public function endpoints_globales_autorizacion_y_panel_web_de_visitantes_bloqueados(): void
    {
        Queue::fake();
        Event::fake([CallIncoming::class, CallCancelled::class, CallEnded::class]);

        $role = RingCodePermissionsSeeder::ensureDefaultRole();
        $owner = Usuario::factory()->create(['correo' => 'web.blk.owner@ringcode.test']);
        $stranger = Usuario::factory()->create(['correo' => 'web.blk.stranger@ringcode.test']);
        $noRoleUser = Usuario::factory()->create(['correo' => 'web.blk.norole@ringcode.test']);
        $owner->roles()->sync([$role->id]);
        $stranger->roles()->sync([$role->id]);

        $doorbell = Doorbell::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Oficina Central',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'office',
        ]);

        // Usuario sin permisos recibe 403 en API y panel web
        Sanctum::actingAs($noRoleUser);
        $this->getJson('/api/v1/blocked-callers')->assertForbidden();
        $this->postJson('/api/v1/blocked-callers', ['caller_id' => 'visitor-no-perm-1'])->assertForbidden();

        Auth::shouldUse('web');
        $this->withoutMiddleware(self::WEB_BYPASS_MIDDLEWARE);
        $this->actingAs($noRoleUser, 'web')
            ->get('/ringcode/bloqueados')
            ->assertForbidden();

        // Bloqueo global a nivel cuenta vía POST /api/v1/blocked-callers (sin doorbell_uuid)
        $globalCallerId = 'android-sync-caller-001';
        Sanctum::actingAs($owner);
        $globalBlock = $this->postJson('/api/v1/blocked-callers', [
            'caller_id' => $globalCallerId,
            'caller_label' => 'Bloqueo desde App',
            'reason' => 'Sincronizado desde Room',
        ])->assertCreated();

        $globalBlockId = (int) $globalBlock->json('id');

        // El bloqueo global aplica a los timbres del usuario
        $this->postJson('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'visitor_device_id' => $globalCallerId,
        ])->assertForbidden();

        // Extraño no puede listar ni desbloquear el registro ajeno
        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/doorbells/{$doorbell->uuid}/blocked-callers")->assertForbidden();
        $this->deleteJson("/api/v1/blocked-callers/{$globalBlockId}")->assertForbidden();

        // Propietario lista y desbloquea por caller_id
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/blocked-callers')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.caller_id', $globalCallerId);

        $this->deleteJson("/api/v1/blocked-callers/caller/{$globalCallerId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('blocked_callers', ['id' => $globalBlockId]);

        // Flujo completo del panel web: crear llamada -> bloquear desde bitácora -> listar -> desbloquear
        $webVisitorId = (string) Str::uuid();
        $call = CallLog::query()->create([
            'doorbell_id' => $doorbell->id,
            'visitor_device_id' => $webVisitorId,
            'visitor_fingerprint' => hash('sha256', 'web-panel-fp'),
            'caller_label' => 'Visitante Panel Web',
            'status' => CallLog::STATUS_ENDED,
            'started_at' => now()->subMinutes(3),
            'ended_at' => now()->subMinutes(2),
        ]);

        Auth::shouldUse('web');
        $this->actingAs($owner, 'web')
            ->get('/ringcode/llamadas')
            ->assertOk()
            ->assertSee('Visitante Panel Web')
            ->assertSee('Bloquear');

        $this->actingAs($owner, 'web')
            ->post('/ringcode/bloqueados', [
                'call_uuid' => $call->uuid,
                'reason' => 'Bloqueado desde bitácora web',
                'duration_preset' => '7d',
            ])
            ->assertRedirect(route('ringcode.blocked-callers.index'));

        $webBlock = BlockedCaller::query()->where('caller_id', $webVisitorId)->firstOrFail();

        $this->actingAs($owner, 'web')
            ->get('/ringcode/bloqueados')
            ->assertOk()
            ->assertSee('Visitantes Bloqueados')
            ->assertSee('Visitante Panel Web')
            ->assertSee('Oficina Central');

        $this->actingAs($owner, 'web')
            ->delete("/ringcode/bloqueados/{$webBlock->id}")
            ->assertRedirect(route('ringcode.blocked-callers.index'));

        $this->assertDatabaseMissing('blocked_callers', ['id' => $webBlock->id]);
    }
}
