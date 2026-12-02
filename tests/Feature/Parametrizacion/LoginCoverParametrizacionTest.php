<?php

namespace Tests\Feature\Parametrizacion;

use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\CheckPendingDocuments;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginCoverParametrizacionTest extends TestCase
{
    use RefreshDatabase;

    private const MIDDLEWARE = [CheckActiveSession::class, CheckPendingDocuments::class];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3', [
            'url' => 'http://minio.test:9000/framedev-bucket',
        ]);
        Cache::flush();
    }

    /**
     * @param list<string> $slugs
     */
    private function userWith(array $slugs): Usuario
    {
        $user = Usuario::factory()->create();
        $rol = Role::create(['name' => 'Rol '.uniqid()]);

        foreach ($slugs as $slug) {
            $rol->permissions()->attach(Permission::create(['slug' => $slug, 'name' => $slug, 'module' => 'Parametrización']));
        }

        $user->roles()->attach($rol);

        return $user;
    }

    #[Test]
    public function sin_permiso_no_puede_ver_la_parametrizacion_de_portada_login(): void
    {
        $this->actingAs($this->userWith([]))
            ->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.parametrizacion.login-cover.index'))
            ->assertForbidden();
    }

    #[Test]
    public function con_permiso_de_lectura_ve_el_formulario_pero_no_puede_modificar(): void
    {
        $user = $this->userWith(['parametrizacion.view']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.parametrizacion.login-cover.index'))
            ->assertOk()
            ->assertSee('Imagen de login para tema claro')
            ->assertSee('1600 × 1200 px')
            ->assertSee('No cuenta con permiso para modificar');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.login-cover.update', 'light'), [
                'cover' => UploadedFile::fake()->image('cover.png', 1600, 1200),
            ])
            ->assertForbidden();
    }

    #[Test]
    public function una_imagen_valida_se_guarda_en_branding_de_s3_y_se_refleja_en_logincover(): void
    {
        $user = $this->userWith(['parametrizacion.view', 'parametrizacion.login_cover.edit']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.login-cover.update', 'dark'), [
                'cover' => UploadedFile::fake()->image('cover.jpg', 1600, 1200),
            ])
            ->assertRedirect(route('admin.parametrizacion.login-cover.index'))
            ->assertSessionHasNoErrors();

        $file = (string) ConfiguracionSistema::where('clave', 'parametrizacion_login_cover_dark')->value('valor');
        $this->assertStringStartsWith('branding/login-cover-dark-', $file);
        Storage::disk('s3')->assertExists($file);

        $expectedMinioUrl = Storage::disk('s3')->url($file);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.parametrizacion.login-cover.index'))
            ->assertSee($expectedMinioUrl, false)
            ->assertSee('assets/media/images/2600x1600/1.png'); // el claro sigue siendo el original

        // Verifica que el partial logincover.blade.php renderiza la URL de MinIO para dark y el default para light.
        $renderedPartial = view('layouts.backend.partials.logincover')->render();
        $this->assertStringContainsString($expectedMinioUrl, $renderedPartial);
        $this->assertStringContainsString('assets/media/images/2600x1600/1.png', $renderedPartial);
    }

    #[Test]
    public function rechaza_formatos_no_admitidos_resolucion_baja_o_proporcion_invalida(): void
    {
        $user = $this->userWith(['parametrizacion.login_cover.edit']);
        $url = route('admin.parametrizacion.login-cover.update', 'light');

        // Resolución insuficiente
        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['cover' => UploadedFile::fake()->image('small.png', 400, 300)])
            ->assertSessionHasErrors('cover');

        // Proporción demasiado alargada (4:1, fuera de 0.5:1 - 2.5:1)
        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['cover' => UploadedFile::fake()->image('banner.png', 2400, 600)])
            ->assertSessionHasErrors('cover');

        // Formato no admitido (SVG)
        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, [
                'cover' => UploadedFile::fake()->createWithContent(
                    'cover.svg',
                    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 1200"><rect width="1600" height="1200"/></svg>'
                ),
            ])
            ->assertSessionHasErrors('cover');

        // Contenido falso con extensión .png
        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['cover' => UploadedFile::fake()->createWithContent('fake.png', 'not-an-image')])
            ->assertSessionHasErrors('cover');

        $this->assertSame([], Storage::disk('s3')->allFiles('branding'));
    }

    #[Test]
    public function reemplazar_una_imagen_elimina_la_anterior_en_s3(): void
    {
        $user = $this->userWith(['parametrizacion.login_cover.edit']);
        $url = route('admin.parametrizacion.login-cover.update', 'light');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['cover' => UploadedFile::fake()->image('first.png', 1200, 900)])
            ->assertSessionHasNoErrors();
        $first = (string) ConfiguracionSistema::where('clave', 'parametrizacion_login_cover_light')->value('valor');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['cover' => UploadedFile::fake()->image('second.jpg', 1600, 1200)])
            ->assertSessionHasNoErrors();
        $second = (string) ConfiguracionSistema::where('clave', 'parametrizacion_login_cover_light')->value('valor');

        $this->assertNotSame($first, $second);
        Storage::disk('s3')->assertMissing($first);
        Storage::disk('s3')->assertExists($second);
    }

    #[Test]
    public function restablecer_vuelve_a_la_imagen_original_y_elimina_el_archivo(): void
    {
        $user = $this->userWith(['parametrizacion.view', 'parametrizacion.login_cover.edit']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.login-cover.update', 'light'), [
                'cover' => UploadedFile::fake()->image('cover.png', 1600, 1200),
            ]);
        $file = (string) ConfiguracionSistema::where('clave', 'parametrizacion_login_cover_light')->value('valor');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->delete(route('admin.parametrizacion.login-cover.reset', 'light'))
            ->assertRedirect(route('admin.parametrizacion.login-cover.index'));

        Storage::disk('s3')->assertMissing($file);
        $this->assertSame('', ConfiguracionSistema::where('clave', 'parametrizacion_login_cover_light')->value('valor'));
    }

    #[Test]
    public function guardar_variables_del_sistema_no_borra_las_imagenes_de_login(): void
    {
        $user = $this->userWith(['parametrizacion.login_cover.edit', 'system.config']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.login-cover.update', 'light'), [
                'cover' => UploadedFile::fake()->image('cover.png', 1600, 1200),
            ]);
        $file = (string) ConfiguracionSistema::where('clave', 'parametrizacion_login_cover_light')->value('valor');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->put(route('admin.config.update'), []);

        $this->assertSame($file, ConfiguracionSistema::where('clave', 'parametrizacion_login_cover_light')->value('valor'));
    }
}
