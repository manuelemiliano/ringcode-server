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

class LogoParametrizacionTest extends TestCase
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

    private function svg(string $viewBox = '0 0 450 100', string $body = '<rect width="450" height="100"/>'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'logo.svg',
            '<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg" viewBox="'.$viewBox.'">'.$body.'</svg>'
        );
    }

    #[Test]
    public function sin_permiso_no_puede_ver_la_parametrizacion(): void
    {
        $this->actingAs($this->userWith([]))
            ->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.parametrizacion.logos.index'))
            ->assertForbidden();
    }

    #[Test]
    public function con_permiso_de_lectura_ve_el_formulario_pero_no_puede_modificar(): void
    {
        $user = $this->userWith(['parametrizacion.view']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.parametrizacion.logos.index'))
            ->assertOk()
            ->assertSee('Logotipo para tema claro')
            ->assertSee('450 × 100 px')
            ->assertSee('No cuenta con permiso para modificar');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.logos.update', 'light'), ['logo' => $this->svg()])
            ->assertForbidden();
    }

    #[Test]
    public function un_svg_valido_reemplaza_el_logotipo_y_se_refleja_en_el_sidebar(): void
    {
        $user = $this->userWith(['parametrizacion.view', 'parametrizacion.logos.edit']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.logos.update', 'dark'), ['logo' => $this->svg()])
            ->assertRedirect(route('admin.parametrizacion.logos.index'))
            ->assertSessionHasNoErrors();

        $file = (string) ConfiguracionSistema::where('clave', 'parametrizacion_logo_dark')->value('valor');
        $this->assertStringStartsWith('branding/logo-dark-', $file);
        Storage::disk('s3')->assertExists($file);

        $expectedMinioUrl = Storage::disk('s3')->url($file);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->get(route('admin.parametrizacion.logos.index'))
            ->assertSee($expectedMinioUrl, false)
            ->assertSee('assets/media/app/default-logo.svg'); // el claro sigue siendo el original
    }

    #[Test]
    public function rechaza_svg_con_scripts_o_proporcion_incorrecta(): void
    {
        $user = $this->userWith(['parametrizacion.logos.edit']);
        $url = route('admin.parametrizacion.logos.update', 'light');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['logo' => $this->svg(body: '<script>alert(1)</script>')])
            ->assertSessionHasErrors('logo');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['logo' => $this->svg(body: '<rect onload="alert(1)" width="1" height="1"/>')])
            ->assertSessionHasErrors('logo');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['logo' => $this->svg('0 0 100 100')]) // cuadrado 1:1
            ->assertSessionHasErrors('logo');

        $this->assertSame([], Storage::disk('s3')->allFiles('branding'));
    }

    #[Test]
    public function valida_medidas_y_formato_de_imagenes_raster(): void
    {
        $user = $this->userWith(['parametrizacion.logos.edit']);
        $url = route('admin.parametrizacion.logos.update', 'light');

        // Muy pequeña (aunque con proporción correcta)
        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['logo' => UploadedFile::fake()->image('logo.png', 180, 40)])
            ->assertSessionHasErrors('logo');

        // Formato no admitido
        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['logo' => UploadedFile::fake()->image('logo.jpg', 450, 100)])
            ->assertSessionHasErrors('logo');

        // Correcta
        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post($url, ['logo' => UploadedFile::fake()->image('logo.png', 450, 100)])
            ->assertSessionHasNoErrors();
    }

    #[Test]
    public function restablecer_vuelve_al_logotipo_original_y_elimina_el_archivo(): void
    {
        $user = $this->userWith(['parametrizacion.view', 'parametrizacion.logos.edit']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.logos.update', 'light'), ['logo' => $this->svg()]);
        $file = (string) ConfiguracionSistema::where('clave', 'parametrizacion_logo_light')->value('valor');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->delete(route('admin.parametrizacion.logos.reset', 'light'))
            ->assertRedirect(route('admin.parametrizacion.logos.index'));

        Storage::disk('s3')->assertMissing($file);
        $this->assertSame('', ConfiguracionSistema::where('clave', 'parametrizacion_logo_light')->value('valor'));
    }

    #[Test]
    public function guardar_variables_del_sistema_no_borra_los_logotipos(): void
    {
        $user = $this->userWith(['parametrizacion.logos.edit', 'system.config']);

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->post(route('admin.parametrizacion.logos.update', 'light'), ['logo' => $this->svg()]);
        $file = (string) ConfiguracionSistema::where('clave', 'parametrizacion_logo_light')->value('valor');

        $this->actingAs($user)->withoutMiddleware(self::MIDDLEWARE)
            ->put(route('admin.config.update'), []);

        $this->assertSame($file, ConfiguracionSistema::where('clave', 'parametrizacion_logo_light')->value('valor'));
    }
}
