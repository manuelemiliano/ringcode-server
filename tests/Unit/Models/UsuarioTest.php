<?php

namespace Tests\Unit\Models;

use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\ConfiguracionUsuario;
use App\Models\Documento;
use App\Models\DocumentoAceptacion;
use App\Models\DocumentoVersion;
use App\Models\PasswordHistory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Audit\AuditChangeCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UsuarioTest extends TestCase
{
    use RefreshDatabase; // Borra y crea la BD en cada test

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function it_can_check_if_user_has_permission_through_roles()
    {
        // 1. Crear un Usuario
        $user = Usuario::factory()->create();

        // 2. Crear un Permiso y un Rol
        $permiso = Permission::create(['slug' => 'test.permission', 'name' => 'Test', 'module' => 'Test']);
        $rol = Role::create(['name' => 'Tester']);

        // 3. Asignar Permiso al Rol y Rol al Usuario
        $rol->permissions()->attach($permiso);
        $user->roles()->attach($rol);

        // 4. Aserción: El usuario DEBE tener el permiso
        $this->assertTrue($user->hasPermission('test.permission'));

        // 5. Aserción: El usuario NO debe tener un permiso falso
        $this->assertFalse($user->hasPermission('fake.permission'));
    }

    #[Test]
    public function it_can_check_user_roles_and_document_acceptances(): void
    {
        $user = Usuario::factory()->create();
        $role = Role::create(['name' => 'Auditor']);
        $user->roles()->attach($role);

        $this->assertTrue($user->hasRole('Auditor'));
        $this->assertFalse($user->hasRole('Super Admin'));

        $tipo = Catalogo::create(['catalogo' => 'DOC_TIPO_PRIV', 'etiqueta' => 'Privacidad', 'activo' => 'true', 'orden' => 1]);
        $status = Catalogo::create(['catalogo' => 'DOC_PUBLICADO', 'etiqueta' => 'Publicado', 'activo' => 'true', 'orden' => 1]);
        $doc = Documento::create([
            'nombre' => 'Aviso de Privacidad',
            'slug' => 'aviso-privacidad',
            'cat_tipo_documento' => $tipo->id,
            'obligatorio' => true,
        ]);
        $version = DocumentoVersion::create([
            'documento_id' => $doc->id,
            'version' => '1.0',
            'contenido' => 'Texto legal',
            'cat_status' => $status->id,
            'fecha_publicacion' => now(),
        ]);

        $this->assertFalse($user->haAceptadoVersion($version->id));

        DocumentoAceptacion::create([
            'usuario_id' => $user->id,
            'documento_version_id' => $version->id,
            'aceptado_en' => now(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        $this->assertTrue($user->haAceptadoVersion($version->id));
    }

    #[Test]
    public function it_manages_eav_configs_plain_and_encrypted_with_history_and_fallbacks(): void
    {
        $activo = Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        $historico = Catalogo::create(['catalogo' => 'CFG_HISTORICO', 'etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]);

        ConfiguracionSistema::create([
            'clave' => 'security_pii_fields',
            'valor' => json_encode(['celular'], JSON_THROW_ON_ERROR),
            'tipo_dato' => 'array',
            'categoria' => 'Seguridad',
        ]);

        $user = Usuario::factory()->create();

        // Valor por defecto si no existe configuración
        $this->assertSame('default_val', $user->getConfig('tema', 'default_val'));

        // Configuración plana y versionado histórico
        $user->setConfig('tema', 'claro');
        $this->assertSame('claro', $user->getConfig('tema'));

        // Guardar mismo valor no genera histórico duplicado
        $user->setConfig('tema', 'claro');
        $this->assertSame(1, ConfiguracionUsuario::where('usuario_id', $user->id)->where('clave', 'tema')->count());

        // Cambiar valor mueve el anterior a CFG_HISTORICO y crea nuevo CFG_ACTIVO
        $user->setConfig('tema', 'oscuro');
        $this->assertSame('oscuro', $user->getConfig('tema'));
        $this->assertSame(1, ConfiguracionUsuario::where('usuario_id', $user->id)->where('clave', 'tema')->where('cat_status', $historico->id)->count());
        $this->assertSame(1, ConfiguracionUsuario::where('usuario_id', $user->id)->where('clave', 'tema')->where('cat_status', $activo->id)->count());

        // Configuración PII cifrada en BD y descifrada en lectura
        $user->setConfig('celular', '5512345678');
        $rawRow = ConfiguracionUsuario::where('usuario_id', $user->id)
            ->where('clave', 'celular')
            ->where('cat_status', $activo->id)
            ->firstOrFail();

        $this->assertNotSame('5512345678', $rawRow->valor);
        $this->assertSame('5512345678', Crypt::decryptString($rawRow->valor));
        $this->assertSame('5512345678', $user->getConfig('celular'));

        // Si el ciphertext en BD está corrupto, getConfig retorna el default sin lanzar excepción
        $rawRow->update(['valor' => 'not-valid-ciphertext']);
        $this->assertSame('fallback', $user->getConfig('celular', 'fallback'));
    }

    #[Test]
    public function set_config_returns_silently_when_catalogs_are_missing_and_records_audit_when_active(): void
    {
        $user = Usuario::factory()->create();

        // Sin CFG_ACTIVO / CFG_HISTORICO no debe fallar ni insertar filas
        $user->setConfig('tema', 'oscuro');
        $this->assertSame(0, ConfiguracionUsuario::where('usuario_id', $user->id)->count());

        Catalogo::create(['catalogo' => 'CFG_ACTIVO', 'etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]);
        Catalogo::create(['catalogo' => 'CFG_HISTORICO', 'etiqueta' => 'Histórico', 'activo' => 'true', 'orden' => 2]);

        $collector = app(AuditChangeCollector::class);
        $tracked = $collector->recordDuring(static function () use ($user): void {
            $user->setConfig('paginacion', '25');
        });

        $this->assertCount(1, $tracked['changes']);
        $this->assertSame('Usuario', $tracked['changes'][0]['entity']);
        $this->assertSame('created', $tracked['changes'][0]['event']);
        $this->assertSame(['eav.paginacion' => '25'], $tracked['changes'][0]['after']);
    }

    #[Test]
    public function it_hides_sensitive_attributes_and_applies_dynamic_pii_casts(): void
    {
        $user = Usuario::factory()->create();
        $array = $user->toArray();

        $this->assertArrayNotHasKey('password', $array);
        $this->assertArrayNotHasKey('remember_token', $array);
        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $array);

        config()->set('app.encrypt_pii', false);
        $castsOff = $user->getCasts();
        $this->assertArrayNotHasKey('celular', $castsOff);

        config()->set('app.encrypt_pii', true);
        $castsOn = $user->getCasts();
        $this->assertSame('encrypted', $castsOn['celular']);
        $this->assertSame('encrypted', $castsOn['direccion']);

        // Relación historialPasswords ordenada descendentemente
        PasswordHistory::create(['usuario_id' => $user->id, 'password' => 'hash_1']);
        PasswordHistory::create(['usuario_id' => $user->id, 'password' => 'hash_2']);
        $this->assertCount(2, $user->historialPasswords);
    }
}
