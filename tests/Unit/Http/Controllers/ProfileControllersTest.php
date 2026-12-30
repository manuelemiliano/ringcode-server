<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use App\Http\Controllers\Profile\ApiTokenController;
use App\Http\Controllers\Profile\DataExportController;
use App\Http\Controllers\ProfileController;
use App\Jobs\ExportUserDataJob;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProfileControllersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        Catalogo::create(['catalogo' => 'CFG_HISTORICO', 'etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]);
    }

    #[Test]
    public function profile_controller_actualiza_basicos_adicionales_correo_password_y_preferencias(): void
    {
        Storage::fake(config('filesystems.default', 'local'));
        ConfiguracionSistema::create(['clave' => 'security_history_limit', 'valor' => '2', 'tipo_dato' => 'number', 'categoria' => 'Seguridad']);
        Cache::flush();

        $user = Usuario::factory()->create([
            'nombres' => 'Ana',
            'correo' => 'ana.viejo@ejemplo.com',
            'password' => Hash::make('ClaveVieja#2026'),
            'email_verified_at' => now(),
        ]);
        Auth::login($user);

        $ctrl = new ProfileController();
        $this->assertSame('profile.edit', $ctrl->edit()->name());

        // 1. updateBasic con foto de avatar
        $photo = UploadedFile::fake()->create('avatar.jpg', 100, 'image/jpeg');
        $reqBasic = Request::create('/profile/basic', 'POST', [
            'nombres' => 'Ana María',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Díaz',
        ], [], ['photo' => $photo]);
        $ctrl->updateBasic($reqBasic);

        $user->refresh();
        $this->assertSame('Ana María', $user->nombres);
        $avatarPath = (string) $user->getConfig('avatar');
        $this->assertStringStartsWith('avatars/', $avatarPath);
        Storage::assertExists($avatarPath);

        // Remover avatar
        $ctrl->updateBasic(Request::create('/profile/basic', 'POST', [
            'nombres' => 'Ana María',
            'apellido_paterno' => 'López',
            'avatar_remove' => '1',
        ]));
        $this->assertSame('', $user->getConfig('avatar'));

        // 2. updateAdditional
        $ctrl->updateAdditional(Request::create('/profile/additional', 'POST', [
            'celular' => '5512345678',
            'correo_alternativo' => 'alt@ejemplo.com',
            'fecha_nacimiento' => '1990-05-15',
        ]));
        $this->assertSame('5512345678', $user->getConfig('celular'));
        $this->assertSame('alt@ejemplo.com', $user->getConfig('correo_alternativo'));

        // 3. updateEmail resetea email_verified_at
        $ctrl->updateEmail(Request::create('/profile/email', 'POST', [
            'correo' => 'ana.nuevo@ejemplo.com',
            'password_confirmation_email' => 'ClaveVieja#2026',
        ]));
        $user->refresh();
        $this->assertSame('ana.nuevo@ejemplo.com', $user->correo);
        $this->assertNull($user->email_verified_at);

        // 4. updatePassword cambia contraseña y guarda historial
        $ctrl->updatePassword(Request::create('/profile/password', 'POST', [
            'current_password' => 'ClaveVieja#2026',
            'password' => 'ClaveNueva#2026',
            'password_confirmation' => 'ClaveNueva#2026',
        ]));
        $this->assertTrue(Hash::check('ClaveNueva#2026', $user->fresh()->password));

        // Reutilizar contraseña del historial es rechazado
        $resReused = $ctrl->updatePassword(Request::create('/profile/password', 'POST', [
            'current_password' => 'ClaveNueva#2026',
            'password' => 'ClaveVieja#2026',
            'password_confirmation' => 'ClaveVieja#2026',
        ]));
        $this->assertSame(302, $resReused->getStatusCode());
        $this->assertTrue(Hash::check('ClaveNueva#2026', $user->fresh()->password));

        // 5. updatePreferences
        $ctrl->updatePreferences(Request::create('/profile/prefs', 'POST', [
            'paginacion' => 50,
            'zona_horaria' => 'America/Mexico_City',
        ]));
        $this->assertSame('50', (string) $user->getConfig('paginacion'));
        $this->assertSame('America/Mexico_City', $user->getConfig('zona_horaria'));
    }

    #[Test]
    public function api_token_controller_crea_y_revoca_tokens_propios(): void
    {
        $user = Usuario::factory()->create();
        Auth::login($user);

        $ctrl = new ApiTokenController();
        $resStore = $ctrl->store(Request::create('/profile/tokens', 'POST', ['token_name' => 'Integracion BI']));
        $this->assertSame(302, $resStore->getStatusCode());
        $this->assertSame(1, $user->tokens()->count());

        $tokenId = $user->tokens()->firstOrFail()->id;
        $resDestroy = $ctrl->destroy($tokenId);
        $this->assertSame(302, $resDestroy->getStatusCode());
        $this->assertSame(0, $user->tokens()->count());
    }

    #[Test]
    public function data_export_controller_encola_exportacion_y_valida_descarga_por_token(): void
    {
        Queue::fake();
        Storage::fake('s3');

        $owner = Usuario::factory()->create();
        $other = Usuario::factory()->create();
        Auth::login($owner);

        $ctrl = new DataExportController();

        // 1. requestExport despacha ExportUserDataJob
        $ctrl->requestExport();
        Queue::assertPushed(ExportUserDataJob::class, static fn (ExportUserDataJob $j): bool => $j->user->id === $owner->id);

        // 2. Token inexistente -> 404
        try {
            $ctrl->downloadFile(Request::create('/export/bad'), 'token-inexistente');
            $this->fail('Se esperaba 404');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        // 3. Token perteneciente a otro usuario -> 403
        Cache::put('export_token_tok-other', ['user_id' => $other->id, 'path' => 'private/exports/a.json'], 60);
        try {
            $ctrl->downloadFile(Request::create('/export/tok-other'), 'tok-other');
            $this->fail('Se esperaba 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // 4. Token válido pero archivo faltante en S3 -> 404
        Cache::put('export_token_tok-miss', ['user_id' => $owner->id, 'path' => 'private/exports/missing.json'], 60);
        try {
            $ctrl->downloadFile(Request::create('/export/tok-miss'), 'tok-miss');
            $this->fail('Se esperaba 404');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        // 5. Token válido con archivo presente en S3 -> StreamedResponse 200
        Storage::disk('s3')->put('private/exports/ready.json', '{"ok":true}');
        Cache::put('export_token_tok-ok', [
            'user_id' => $owner->id,
            'path' => 'private/exports/ready.json',
            'filename' => 'ready.json',
        ], 60);
        $streamRes = $ctrl->downloadFile(Request::create('/export/tok-ok'), 'tok-ok');
        $this->assertSame(200, $streamRes->getStatusCode());
    }
}
