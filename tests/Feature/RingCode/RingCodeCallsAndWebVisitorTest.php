<?php

declare(strict_types=1);

namespace Tests\Feature\RingCode;

use App\Events\RingCode\CallAnswered;
use App\Events\RingCode\CallCancelled;
use App\Events\RingCode\CallEnded;
use App\Events\RingCode\CallIncoming;
use App\Events\RingCode\WebRtcAnswerSent;
use App\Events\RingCode\WebRtcIceCandidateSent;
use App\Events\RingCode\WebRtcOfferSent;
use App\Jobs\RingCode\CleanupCallSnapshotsJob;
use App\Jobs\RingCode\SendCallCancelledFcmJob;
use App\Jobs\RingCode\SendIncomingCallFcmJob;
use App\Models\CallLog;
use App\Models\Doorbell;
use App\Models\DoorbellMember;
use App\Models\UserDevice;
use App\Models\Usuario;
use App\Services\RingCode\FcmService;
use Database\Seeders\RingCodePermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RingCodeCallsAndWebVisitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('local');
        config()->set('ringcode.snapshots.disk', 'local');
        config()->set('ringcode.turn.stun_urls', ['stun:stun.l.google.com:19302']);
        config()->set('ringcode.turn.turn_urls', ['turn:turn.ringcode.test:3478']);
        config()->set('ringcode.turn.static_auth_secret', 'coturn-secret-key');
    }

    #[Test]
    public function flujo_completo_de_llamada_geovalla_pausa_webrtc_exclusividad_y_broadcasting_dual(): void
    {
        Queue::fake();
        Event::fake([
            CallIncoming::class,
            CallAnswered::class,
            CallCancelled::class,
            WebRtcOfferSent::class,
            WebRtcAnswerSent::class,
            WebRtcIceCandidateSent::class,
            CallEnded::class,
        ]);

        $appRole = RingCodePermissionsSeeder::ensureDefaultRole();
        $owner = Usuario::factory()->create(['correo' => 'owner.call@ringcode.test']);
        $member = Usuario::factory()->create(['correo' => 'member.call@ringcode.test']);
        $stranger = Usuario::factory()->create(['correo' => 'stranger@ringcode.test']);
        foreach ([$owner, $member, $stranger] as $u) {
            $u->roles()->sync([$appRole->id]);
        }

        $doorbell = Doorbell::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Casa Geovalla',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'home',
            'geofence_enabled' => true,
            'lat' => 19.4326077,
            'lng' => -99.1332080,
            'radius_meters' => 100,
        ]);

        DoorbellMember::query()->create([
            'doorbell_id' => $doorbell->id,
            'user_id' => $owner->id,
            'role' => DoorbellMember::ROLE_OWNER,
            'created_at' => now(),
        ]);
        DoorbellMember::query()->create([
            'doorbell_id' => $doorbell->id,
            'user_id' => $member->id,
            'role' => DoorbellMember::ROLE_MEMBER,
            'created_at' => now(),
        ]);

        // 1. Consulta pública QR (objeto plano sin wrapper)
        $this->getJson("/api/v1/public/qr/{$doorbell->qr_hash}")
            ->assertOk()
            ->assertJsonPath('name', 'Casa Geovalla')
            ->assertJsonPath('geofence_enabled', true);

        // 2. Fuera de geovalla -> 403 Forbidden
        $this->post('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'lat' => 19.4400000,
            'lng' => -99.1500000,
        ], ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertJsonPath('error', 'geofence_violation');

        // 3. Timbre en pausa -> 423 Locked
        $doorbell->forceFill([
            'is_indefinitely_paused' => true,
            'pause_message' => 'No disponible ahora.',
        ])->save();

        $this->post('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'lat' => 19.4326077,
            'lng' => -99.1332080,
        ], ['Accept' => 'application/json'])
            ->assertStatus(423)
            ->assertJsonPath('error', 'doorbell_paused');

        // Reactivar timbre
        $doorbell->forceFill(['is_indefinitely_paused' => false, 'pause_message' => null])->save();

        // 4. Iniciar llamada dentro de geovalla con foto snapshot -> 201
        $snapshot = UploadedFile::fake()->image('visitor.jpg', 320, 240);
        $initRes = $this->post('/api/v1/public/calls/initiate', [
            'qr_hash' => $doorbell->qr_hash,
            'lat' => 19.4326500,
            'lng' => -99.1332200,
            'snapshot' => $snapshot,
        ], ['Accept' => 'application/json']);

        $initRes->assertCreated()
            ->assertJsonStructure(['call_uuid', 'visitor_token', 'ice_servers']);

        $callUuid = (string) $initRes->json('call_uuid');
        $visitorToken = (string) $initRes->json('visitor_token');

        Event::assertDispatched(CallIncoming::class, static function (CallIncoming $event) use ($owner, $member): bool {
            return in_array($owner->id, $event->targetUserIds, true)
                && in_array($member->id, $event->targetUserIds, true);
        });
        Queue::assertPushedOn('high', SendIncomingCallFcmJob::class, static function (SendIncomingCallFcmJob $job) use ($callUuid, $doorbell): bool {
            return ($job->payload['type'] ?? null) === FcmService::TYPE_INCOMING_CALL
                && ($job->payload['call_uuid'] ?? null) === $callUuid
                && ($job->payload['doorbell_uuid'] ?? null) === $doorbell->uuid
                && ($job->payload['doorbell_name'] ?? null) === 'Casa Geovalla'
                && ($job->payload['geofence_verified'] ?? null) === 'true'
                && is_numeric($job->payload['distance_meters'] ?? null);
        });

        // 5. Autenticación dual en /broadcasting/auth (probando driver real de Reverb/Pusher)
        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb.key', 'ringcode-test-key');
        config()->set('broadcasting.connections.reverb.secret', 'ringcode-test-secret');
        config()->set('broadcasting.connections.reverb.app_id', '999001');
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        // 5a. Visitante en private-call.{call_uuid} -> 200
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-call.{$callUuid}",
        ], ['X-Visitor-Token' => $visitorToken])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        // 5b. Visitante intentando canal de usuario -> 403
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-user.{$owner->id}",
        ], ['X-Visitor-Token' => $visitorToken])
            ->assertForbidden();

        // 5c. Residente vía Sanctum Bearer en private-user y private-call -> 200
        $ownerToken = $owner->createToken('android-owner')->plainTextToken;
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '9999.1111',
            'channel_name' => "private-user.{$owner->id}",
        ], ['Authorization' => "Bearer {$ownerToken}"])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '9999.1111',
            'channel_name' => "private-call.{$callUuid}",
        ], ['Authorization' => "Bearer {$ownerToken}"])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        // 5d. Extraño intentando private-call -> 403
        $strangerToken = $stranger->createToken('android-stranger')->plainTextToken;
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '7777.2222',
            'channel_name' => "private-call.{$callUuid}",
        ], ['Authorization' => "Bearer {$strangerToken}"])
            ->assertForbidden();

        // 6. Visitante envía SDP Offer e ICE Candidate -> 202
        $this->postJson("/api/v1/public/calls/{$callUuid}/signal", [
            'type' => 'offer',
            'payload' => ['type' => 'offer', 'sdp' => 'v=0...offer'],
        ], ['X-Visitor-Token' => $visitorToken])
            ->assertAccepted();
        Event::assertDispatched(
            WebRtcOfferSent::class,
            static fn (WebRtcOfferSent $e): bool => str_ends_with((string) ($e->payload['sdp'] ?? ''), "\r\n")
        );

        $this->postJson("/api/v1/public/calls/{$callUuid}/signal", [
            'type' => 'ice-candidate',
            'payload' => ['candidate' => 'candidate:1 1 UDP ...'],
        ], ['X-Visitor-Token' => $visitorToken])
            ->assertAccepted();
        Event::assertDispatched(WebRtcIceCandidateSent::class);

        // 7. Residente consulta credenciales STUN/TURN efímeras (urls siempre List<String>)
        Sanctum::actingAs($owner);
        $iceRes = $this->getJson('/api/v1/calls/ice-servers');
        $iceRes->assertOk()
            ->assertJsonCount(2, 'iceServers')
            ->assertJsonStructure(['iceServers' => [['urls'], ['urls', 'username', 'credential']]]);
        $this->assertIsArray($iceRes->json('iceServers.0.urls'));
        $this->assertIsArray($iceRes->json('iceServers.1.urls'));

        // 8. Miembro rechaza localmente -> 204 sin cancelar llamada
        Sanctum::actingAs($member);
        $this->postJson("/api/v1/calls/{$callUuid}/reject")->assertNoContent();
        $this->assertDatabaseHas('call_logs', ['uuid' => $callUuid, 'status' => CallLog::STATUS_RINGING]);

        // 9. Propietario contesta en exclusiva -> 200, dispara CallCancelled a miembro + FCM 'high'
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/calls/{$callUuid}/answer")
            ->assertOk()
            ->assertJsonPath('call.status', CallLog::STATUS_ANSWERED)
            ->assertJsonPath('call.answered_by_user_id', $owner->id);

        Event::assertDispatched(CallAnswered::class, static fn (CallAnswered $e): bool => $e->callUuid === $callUuid && $e->answeredByUserId === $owner->id);
        Event::assertDispatched(CallCancelled::class, static fn (CallCancelled $e): bool => $e->targetUserIds === [$member->id]);
        Queue::assertPushedOn('high', SendCallCancelledFcmJob::class, static function (SendCallCancelledFcmJob $job) use ($callUuid): bool {
            return $job->callUuid === $callUuid
                && $job->reason === 'answered_elsewhere'
                && $job->type === FcmService::TYPE_CALL_ANSWERED;
        });

        // 10. Miembro intenta contestar después -> 409 Conflict
        Sanctum::actingAs($member);
        $this->postJson("/api/v1/calls/{$callUuid}/answer")->assertStatus(409);

        // 11. Propietario envía SDP Answer, descarga snapshot y finaliza llamada
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/calls/{$callUuid}/signal", [
            'type' => 'answer',
            'payload' => ['type' => 'answer', 'sdp' => 'v=0...answer'],
        ])->assertAccepted();
        Event::assertDispatched(
            WebRtcAnswerSent::class,
            static fn (WebRtcAnswerSent $e): bool => str_ends_with((string) ($e->payload['sdp'] ?? ''), "\r\n")
        );

        $this->get("/api/v1/calls/{$callUuid}/snapshot")->assertOk();

        $this->postJson("/api/v1/calls/{$callUuid}/end")
            ->assertOk()
            ->assertJsonPath('call.status', CallLog::STATUS_ENDED);
        Event::assertDispatched(CallEnded::class);
        Queue::assertPushedOn('high', SendCallCancelledFcmJob::class, static function (SendCallCancelledFcmJob $job) use ($callUuid): bool {
            return $job->callUuid === $callUuid
                && $job->reason === 'ended'
                && $job->type === FcmService::TYPE_CALL_ENDED;
        });

        // 12. Historial paginado (PaginatedLogsResponse + CallLogDto)
        $this->getJson("/api/v1/doorbells/{$doorbell->uuid}/logs?page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 1)
            ->assertJsonPath('data.0.call_uuid', $callUuid)
            ->assertJsonPath('data.0.doorbell_uuid', $doorbell->uuid)
            ->assertJsonPath('data.0.doorbell_name', 'Casa Geovalla');
    }

    #[Test]
    public function visitante_puede_cancelar_timbrado_y_condominio_no_expone_datos_personales(): void
    {
        Queue::fake();
        Event::fake([CallIncoming::class, CallCancelled::class, CallEnded::class]);

        $admin = Usuario::factory()->create(['correo' => 'admin.condo@ringcode.test']);
        $resident = Usuario::factory()->create(['correo' => 'privado.residente@ringcode.test', 'nombres' => 'Secreto']);

        $condo = Doorbell::query()->create([
            'owner_id' => $admin->id,
            'name' => 'Residencial Norte',
            'type' => Doorbell::TYPE_CONDOMINIUM,
            'asset_category' => 'apartment',
        ]);
        $unit = Doorbell::query()->create([
            'owner_id' => $resident->id,
            'parent_doorbell_id' => $condo->id,
            'unit_label' => '302-B',
            'name' => 'Residencial Norte - 302-B',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'apartment',
        ]);

        // GET /api/v1/public/qr/{qr_hash} NO debe filtrar correo ni nombre del residente
        $qrRes = $this->getJson("/api/v1/public/qr/{$condo->qr_hash}");
        $qrRes->assertOk()
            ->assertJsonPath('units.0.unit_label', '302-B')
            ->assertJsonPath('units.0.unit_uuid', $unit->uuid);
        $this->assertStringNotContainsString('privado.residente@ringcode.test', (string) $qrRes->getContent());
        $this->assertStringNotContainsString('Secreto', (string) $qrRes->getContent());

        // Iniciar llamada a unidad y cancelar
        $init = $this->postJson('/api/v1/public/calls/initiate', [
            'qr_hash' => $condo->qr_hash,
            'unit_uuid' => $unit->uuid,
        ])->assertCreated();

        $callUuid = (string) $init->json('call_uuid');
        $visitorToken = (string) $init->json('visitor_token');

        $this->withHeaders(['X-Visitor-Token' => $visitorToken])
            ->postJson("/api/v1/public/calls/{$callUuid}/cancel")
            ->assertNoContent();

        $this->assertDatabaseHas('call_logs', [
            'uuid' => $callUuid,
            'status' => CallLog::STATUS_CANCELLED,
        ]);
        Event::assertDispatched(CallCancelled::class);
        Queue::assertPushedOn('high', SendCallCancelledFcmJob::class, static function (SendCallCancelledFcmJob $job) use ($callUuid): bool {
            return $job->callUuid === $callUuid
                && $job->reason === 'visitor_cancelled'
                && $job->type === FcmService::TYPE_CALL_CANCELLED;
        });

        // Módulo web público GET /q/{qr_hash} con Permissions-Policy habilitada
        $webRes = $this->get("/q/{$condo->qr_hash}");
        $webRes->assertOk()
            ->assertSee('Residencial Norte')
            ->assertSee('302-B')
            ->assertDontSee('privado.residente@ringcode.test');
        $this->assertSame(
            'geolocation=(self), microphone=(self), camera=(self)',
            $webRes->headers->get('Permissions-Policy')
        );
    }

    #[Test]
    public function cleanup_job_borra_snapshots_expirados_y_fcm_limpia_tokens_unregistered(): void
    {
        $owner = Usuario::factory()->create();
        $doorbell = Doorbell::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Oficina',
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'office',
        ]);

        Storage::disk('local')->put('ringcode/snapshots/old.jpg', 'old-bytes');
        Storage::disk('local')->put('ringcode/snapshots/fresh.jpg', 'fresh-bytes');

        $oldCall = CallLog::query()->create([
            'doorbell_id' => $doorbell->id,
            'status' => CallLog::STATUS_ENDED,
            'snapshot_path' => 'ringcode/snapshots/old.jpg',
            'started_at' => now()->subHours(30),
        ]);
        $oldCall->forceFill(['created_at' => now()->subHours(30)])->save();

        $freshCall = CallLog::query()->create([
            'doorbell_id' => $doorbell->id,
            'status' => CallLog::STATUS_ENDED,
            'snapshot_path' => 'ringcode/snapshots/fresh.jpg',
            'started_at' => now()->subHours(2),
        ]);

        (new CleanupCallSnapshotsJob(24))->handle();

        Storage::disk('local')->assertMissing('ringcode/snapshots/old.jpg');
        Storage::disk('local')->assertExists('ringcode/snapshots/fresh.jpg');
        $this->assertNull($oldCall->fresh()?->snapshot_path);
        $this->assertSame('ringcode/snapshots/fresh.jpg', $freshCall->fresh()?->snapshot_path);

        // FCM HTTP v1 test: limpia tokens UNREGISTERED e INVALID_ARGUMENT (message.token), pero conserva errores ajenos al token
        UserDevice::query()->create([
            'user_id' => $owner->id,
            'device_id' => 'dev-ok',
            'fcm_token' => 'token-valid',
        ]);
        UserDevice::query()->create([
            'user_id' => $owner->id,
            'device_id' => 'dev-stale',
            'fcm_token' => 'token-unregistered',
        ]);
        UserDevice::query()->create([
            'user_id' => $owner->id,
            'device_id' => 'dev-invalid-arg',
            'fcm_token' => 'pending_fcm_token',
        ]);
        UserDevice::query()->create([
            'user_id' => $owner->id,
            'device_id' => 'dev-server-err',
            'fcm_token' => 'token-server-error',
        ]);

        config()->set('ringcode.fcm.enabled', true);
        config()->set('ringcode.fcm.project_id', 'ringcode-demo');
        config()->set('ringcode.fcm.access_token', 'fake-oauth-token');

        Http::fake([
            'https://fcm.googleapis.com/v1/projects/ringcode-demo/messages:send' => function (Request $request) {
                $body = $request->data();
                $token = (string) ($body['message']['token'] ?? '');

                if ($token === 'token-unregistered') {
                    return Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404);
                }

                if ($token === 'pending_fcm_token') {
                    return Http::response([
                        'error' => [
                            'code' => 400,
                            'message' => 'The registration token is not a valid FCM registration token',
                            'status' => 'INVALID_ARGUMENT',
                            'details' => [
                                ['errorCode' => 'INVALID_ARGUMENT'],
                                ['fieldViolations' => [['field' => 'message.token']]],
                            ],
                        ],
                    ], 400);
                }

                if ($token === 'token-server-error') {
                    return Http::response(['error' => ['code' => 500, 'status' => 'INTERNAL']], 500);
                }

                return Http::response(['name' => 'projects/ringcode-demo/messages/123'], 200);
            },
        ]);

        $result = app(FcmService::class)->sendHighPriorityData(
            ['token-valid', 'token-unregistered', 'pending_fcm_token', 'token-server-error'],
            ['event' => 'call.incoming', 'call_uuid' => 'uuid-123']
        );

        $this->assertSame(1, $result['sent']);
        $this->assertSame(3, $result['failed']);
        $this->assertDatabaseHas('user_devices', ['device_id' => 'dev-ok', 'fcm_token' => 'token-valid']);
        $this->assertDatabaseHas('user_devices', ['device_id' => 'dev-stale', 'fcm_token' => null]);
        $this->assertDatabaseHas('user_devices', ['device_id' => 'dev-invalid-arg', 'fcm_token' => null]);
        $this->assertDatabaseHas('user_devices', ['device_id' => 'dev-server-err', 'fcm_token' => 'token-server-error']);
    }

    #[Test]
    public function fcm_envia_payloads_data_only_de_alta_prioridad_para_llamada_entrante_y_estados(): void
    {
        $owner = Usuario::factory()->create();
        $member = Usuario::factory()->create();

        UserDevice::query()->create([
            'user_id' => $owner->id,
            'device_id' => 'android-owner-1',
            'fcm_token' => 'fcm-token-owner',
        ]);
        UserDevice::query()->create([
            'user_id' => $member->id,
            'device_id' => 'android-member-1',
            'fcm_token' => 'fcm-token-member',
        ]);

        // Generar clave RSA temporal para probar firma JWT OAuth2 + resolución automática de project_id
        $keyResource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($keyResource);
        $privateKeyPem = '';
        $this->assertTrue(openssl_pkey_export($keyResource, $privateKeyPem));

        config()->set('ringcode.fcm.enabled', true);
        config()->set('ringcode.fcm.project_id', '');
        config()->set('ringcode.fcm.access_token', '');
        config()->set('ringcode.fcm.credentials_json', (string) json_encode([
            'project_id' => 'ringcode-auto-proj',
            'client_email' => 'firebase-adminsdk@ringcode-auto-proj.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));

        /** @var list<array<string, mixed>> $capturedPayloads */
        $capturedPayloads = [];

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'oauth-token-generated',
                'expires_in' => 3600,
            ], 200),
            'https://fcm.googleapis.com/v1/projects/ringcode-auto-proj/messages:send' => function (Request $request) use (&$capturedPayloads) {
                /** @var array<string, mixed> $body */
                $body = $request->data();
                $capturedPayloads[] = $body;

                return Http::response(['name' => 'projects/ringcode-auto-proj/messages/ok'], 200);
            },
        ]);

        $fcmService = app(FcmService::class);

        // 1. Incoming call data-only
        (new SendIncomingCallFcmJob(
            [$owner->id, $member->id],
            [
                'call_uuid' => 'call-uuid-101',
                'doorbell_uuid' => 'doorbell-uuid-01',
                'doorbell_name' => 'Puerta Principal',
                'unit_label' => 'Depto 101',
                'snapshot_url' => 'https://ringcode.test/api/v1/calls/call-uuid-101/snapshot',
                'geofence_verified' => 'true',
                'distance_meters' => '12',
            ]
        ))->handle($fcmService);

        // 2. Call answered (excluye dispositivo que contestó)
        (new SendCallCancelledFcmJob(
            [$owner->id, $member->id],
            'call-uuid-101',
            'answered_elsewhere',
            'android-owner-1',
            FcmService::TYPE_CALL_ANSWERED
        ))->handle($fcmService);

        // 3. Call cancelled
        (new SendCallCancelledFcmJob(
            [$owner->id],
            'call-uuid-102',
            'visitor_cancelled',
            null,
            FcmService::TYPE_CALL_CANCELLED
        ))->handle($fcmService);

        // 4. Call ended
        (new SendCallCancelledFcmJob(
            [$owner->id],
            'call-uuid-101',
            'ended',
            null,
            FcmService::TYPE_CALL_ENDED
        ))->handle($fcmService);

        $this->assertCount(5, $capturedPayloads);

        // Verificar estructura incoming_call (solo data + android.priority=high, sin notification)
        $incomingMsg = $capturedPayloads[0]['message'];
        $this->assertIsArray($incomingMsg);
        $this->assertArrayNotHasKey('notification', $incomingMsg);
        $this->assertSame('high', $incomingMsg['android']['priority'] ?? null);
        $this->assertSame('incoming_call', $incomingMsg['data']['type'] ?? null);
        $this->assertSame('call-uuid-101', $incomingMsg['data']['call_uuid'] ?? null);
        $this->assertSame('Puerta Principal', $incomingMsg['data']['doorbell_name'] ?? null);
        $this->assertSame('Depto 101', $incomingMsg['data']['unit_label'] ?? null);
        $this->assertSame('true', $incomingMsg['data']['geofence_verified'] ?? null);
        $this->assertSame('12', $incomingMsg['data']['distance_meters'] ?? null);

        // Verificar call_answered solo se envió al otro dispositivo (member)
        $answeredMsg = $capturedPayloads[2]['message'];
        $this->assertIsArray($answeredMsg);
        $this->assertSame('fcm-token-member', $answeredMsg['token'] ?? null);
        $this->assertSame('call_answered', $answeredMsg['data']['type'] ?? null);
        $this->assertSame('call-uuid-101', $answeredMsg['data']['call_uuid'] ?? null);

        // Verificar call_cancelled
        $cancelledMsg = $capturedPayloads[3]['message'];
        $this->assertIsArray($cancelledMsg);
        $this->assertSame('call_cancelled', $cancelledMsg['data']['type'] ?? null);
        $this->assertSame('call-uuid-102', $cancelledMsg['data']['call_uuid'] ?? null);

        // Verificar call_ended
        $endedMsg = $capturedPayloads[4]['message'];
        $this->assertIsArray($endedMsg);
        $this->assertSame('call_ended', $endedMsg['data']['type'] ?? null);
        $this->assertSame('call-uuid-101', $endedMsg['data']['call_uuid'] ?? null);
    }
}
