<?php

declare(strict_types=1);

namespace RingCode\Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RingCode\Jobs\SendPasswordResetEmailJob;
use RingCode\Jobs\SendVerificationEmailJob;
use RingCode\Models\UserDevice;
use Tests\TestCase;

class RingCodeAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        Mail::fake();
    }

    #[Test]
    public function registro_verificacion_login_fcm_perfil_y_logout_completo(): void
    {
        // 1. Register -> 201 y job en cola 'default'
        $registerRes = $this->postJson('/api/v1/auth/register', [
            'email' => 'residente@ringcode.test',
            'password' => 'SecretPass#2026',
            'name' => 'Ana Pérez López',
        ]);

        $registerRes->assertCreated()
            ->assertJsonPath('user.email', 'residente@ringcode.test');

        $capturedCode = '';
        Queue::assertPushedOn('default', SendVerificationEmailJob::class, function (SendVerificationEmailJob $job) use (&$capturedCode): bool {
            $capturedCode = $job->code;

            return $job->email === 'residente@ringcode.test' && strlen($job->code) === 6;
        });

        // 2. Login antes de verificar -> 403
        $this->postJson('/api/v1/auth/login', [
            'email' => 'residente@ringcode.test',
            'password' => 'SecretPass#2026',
            'device_id' => 'android-pixel-1',
            'fcm_token' => 'fcm-token-initial',
        ])->assertForbidden()
            ->assertJsonPath('error', 'email_not_verified');

        // 3. Reenvío de código
        $this->postJson('/api/v1/auth/resend-verification', [
            'email' => 'residente@ringcode.test',
        ])->assertOk();

        Queue::assertPushed(SendVerificationEmailJob::class, function (SendVerificationEmailJob $job) use (&$capturedCode): bool {
            $capturedCode = $job->code;

            return $job->email === 'residente@ringcode.test';
        });

        // 4. Verify email -> 200 con access_token y registro de dispositivo
        $verifyRes = $this->postJson('/api/v1/auth/verify-email', [
            'email' => 'residente@ringcode.test',
            'code' => $capturedCode,
            'device_id' => 'android-pixel-1',
            'fcm_token' => 'fcm-token-initial',
        ]);

        $verifyRes->assertOk()
            ->assertJsonStructure(['access_token', 'token_type', 'user' => ['id', 'name', 'email']]);

        $token = (string) $verifyRes->json('access_token');
        $this->assertDatabaseHas('user_devices', [
            'device_id' => 'android-pixel-1',
            'fcm_token' => 'fcm-token-initial',
        ]);

        // 5. GET /api/v1/user/profile (UserDto plano sin wrapper)
        $this->withToken($token)
            ->getJson('/api/v1/user/profile')
            ->assertOk()
            ->assertJsonPath('email', 'residente@ringcode.test');

        // 6. PUT /api/v1/user/fcm-token
        $this->withToken($token)
            ->putJson('/api/v1/user/fcm-token', [
                'device_id' => 'android-pixel-1',
                'fcm_token' => 'fcm-token-refreshed',
            ])
            ->assertOk();

        $this->assertDatabaseHas('user_devices', [
            'device_id' => 'android-pixel-1',
            'fcm_token' => 'fcm-token-refreshed',
        ]);

        // 7. POST /api/v1/auth/logout -> 204 y desvincula fcm_token
        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $device = UserDevice::query()->where('device_id', 'android-pixel-1')->firstOrFail();
        $this->assertNull($device->fcm_token);

        // 8. Login ya verificado -> 200
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'residente@ringcode.test',
            'password' => 'SecretPass#2026',
            'device_id' => 'android-pixel-1',
            'fcm_token' => 'fcm-token-login',
        ]);

        $loginRes->assertOk()
            ->assertJsonStructure(['access_token', 'user']);
    }

    #[Test]
    public function recuperacion_y_restablecimiento_de_contrasena_con_codigo_redis(): void
    {
        $user = Usuario::factory()->create([
            'correo' => 'reset@ringcode.test',
            'password' => Hash::make('OldPassword#2026'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->createToken('old-device');

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'reset@ringcode.test',
        ])->assertOk();

        $resetCode = '';
        Queue::assertPushedOn('default', SendPasswordResetEmailJob::class, function (SendPasswordResetEmailJob $job) use (&$resetCode): bool {
            $resetCode = $job->code;

            return $job->email === 'reset@ringcode.test' && strlen($job->code) === 6;
        });

        // Código incorrecto -> 422
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'reset@ringcode.test',
            'code' => '000000',
            'password' => 'NewPassword#2026',
        ])->assertUnprocessable();

        // Código correcto -> 200 y revoca tokens previos
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'reset@ringcode.test',
            'code' => $resetCode,
            'password' => 'NewPassword#2026',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());

        $this->postJson('/api/v1/auth/login', [
            'email' => 'reset@ringcode.test',
            'password' => 'NewPassword#2026',
            'device_id' => 'android-reset-1',
            'fcm_token' => 'fcm-reset-1',
        ])->assertOk();

        // Placeholder pending_fcm_token se normaliza a null para evitar errores 400 en FCM
        $this->postJson('/api/v1/auth/login', [
            'email' => 'reset@ringcode.test',
            'password' => 'NewPassword#2026',
            'device_id' => 'android-placeholder-1',
            'fcm_token' => 'pending_fcm_token',
        ])->assertOk();

        $this->assertDatabaseHas('user_devices', [
            'user_id' => $user->id,
            'device_id' => 'android-placeholder-1',
            'fcm_token' => null,
        ]);
    }
}
