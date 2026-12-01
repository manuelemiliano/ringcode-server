<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\ExportUserDataJob;
use App\Mail\UserDataExportReady;
use App\Models\Catalogo;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\DocumentoVersion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExportUserDataJobTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function export_user_data_job_recopila_datos_sube_a_s3_y_envia_correo(): void
    {
        Storage::fake('local');
        Storage::fake('s3');
        Storage::disk('s3')->buildTemporaryUrlsUsing(function (string $path): string {
            return 'https://minio.test/' . $path;
        });
        Mail::fake();

        Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        Catalogo::create(['catalogo' => 'CFG_HISTORICO', 'etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]);
        $tipo = Catalogo::create(['catalogo' => 'DOC_TIPO_EXP', 'etiqueta' => 'Privacidad', 'activo' => 'true', 'orden' => 3]);
        $pub = Catalogo::create(['catalogo' => 'DOC_PUBLICADO', 'etiqueta' => 'Publicado', 'activo' => 'true', 'orden' => 4]);

        $user = Usuario::factory()->create(['correo' => 'export@ejemplo.com']);
        $user->setConfig('tema', 'oscuro');

        $doc = Documento::create([
            'nombre' => 'Aviso Legal',
            'slug' => 'aviso-legal',
            'cat_tipo_documento' => $tipo->id,
            'obligatorio' => true,
        ]);
        $ver = DocumentoVersion::create([
            'documento_id' => $doc->id,
            'version' => '1.0',
            'contenido' => 'Texto',
            'cat_status' => $pub->id,
            'fecha_publicacion' => now(),
        ]);
        DocumentoAceptacion::create([
            'usuario_id' => $user->id,
            'documento_version_id' => $ver->id,
            'aceptado_en' => now(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        // Mock de AuditLog en proceso aislado para evitar conexión real a MongoDB
        $fakeLog = (object) [
            'created_at' => now(),
            'permiso' => 'profile.view',
            'ip' => '127.0.0.1',
            'payload' => ['seccion' => 'datos'],
        ];

        $auditQuery = Mockery::mock();
        $auditQuery->shouldReceive('orderBy')->once()->with('created_at', 'desc')->andReturnSelf();
        $auditQuery->shouldReceive('limit')->once()->with(2000)->andReturnSelf();
        $auditQuery->shouldReceive('get')->once()->andReturn(collect([$fakeLog]));

        $auditAlias = Mockery::mock('alias:App\Models\AuditLog');
        $auditAlias->shouldReceive('where')->once()->with('usuario_id', (int) $user->id)->andReturn($auditQuery);

        $job = new ExportUserDataJob($user);
        $this->assertSame(1200, $job->timeout);
        $job->handle();

        $s3Files = Storage::disk('s3')->files('private/exports');
        $this->assertCount(1, $s3Files);

        $exported = json_decode((string) Storage::disk('s3')->get($s3Files[0]), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($user->id, $exported['meta']['user_id']);
        $this->assertSame('oscuro', $exported['perfil']['tema']);
        $this->assertSame('Aviso Legal', $exported['legal'][0]['doc']);
        $this->assertCount(1, $exported['auditoria']);
        $this->assertSame('profile.view', $exported['auditoria'][0]['accion']);

        Mail::assertSent(UserDataExportReady::class, static function (UserDataExportReady $mail) use ($user): bool {
            return $mail->hasTo($user->correo) && str_starts_with($mail->url, 'https://minio.test/private/exports/');
        });
    }
}
