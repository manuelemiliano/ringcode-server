<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Navigation;

use App\Models\Role;
use App\Models\Usuario;
use App\Services\Navigation\UserMenuRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserMenuRegistryTest extends TestCase
{
    protected function tearDown(): void
    {
        app(UserMenuRegistry::class)->reset();
        parent::tearDown();
    }

    #[Test]
    public function esta_registrado_como_singleton_y_con_alias_en_el_contenedor(): void
    {
        $fromClass = app(UserMenuRegistry::class);
        $fromAlias = app('backend.user-menu');

        $this->assertSame($fromClass, $fromAlias);
        $this->assertTrue($fromClass->hasItem('profile'));
        $this->assertTrue($fromClass->hasItem('users'));
        $this->assertTrue($fromClass->hasItem('roles'));
        $this->assertTrue($fromClass->hasItem('public_site'));
        $this->assertTrue($fromClass->hasFooterItem('theme_switch'));
        $this->assertTrue($fromClass->hasFooterItem('logout'));
    }

    #[Test]
    public function resuelve_elementos_base_respetando_permisos_del_usuario(): void
    {
        $user = $this->mockUsuario(
            nombres: 'Ana López',
            correo: 'ana@example.com',
            roleName: 'Editor',
            permissions: ['edicion.perfil']
        );

        $registry = new UserMenuRegistry();
        $resolved = $registry->resolve($user);

        $this->assertSame('Ana López', $resolved['name']);
        $this->assertSame('ana@example.com', $resolved['subtitle']);
        $this->assertSame('Editor', $resolved['badge']['text'] ?? null);

        $keys = array_column($resolved['items'], 'key');
        $this->assertSame(['profile', 'public_site'], $keys);

        $footerKeys = array_column($resolved['footer_items'], 'key');
        $this->assertSame(['theme_switch', 'logout'], $footerKeys);
    }

    #[Test]
    public function permite_a_packages_agregar_modificar_ordenar_y_eliminar_items_y_footer(): void
    {
        $user = $this->mockUsuario(
            nombres: 'Carlos',
            correo: 'carlos@example.com',
            roleName: 'Admin',
            permissions: ['edicion.perfil', 'users.view', 'roles.view', 'billing.view']
        );

        $registry = new UserMenuRegistry();

        // Package agrega item con badge, separador y modifica un item base
        $registry
            ->addItem('billing', [
                'label' => 'Facturación',
                'icon' => 'ki-filled ki-credit-cart',
                'url' => '/billing',
                'permission' => 'billing.view',
                'badge' => ['text' => 'PRO', 'class' => 'kt-badge kt-badge-sm kt-badge-success'],
                'order' => 15,
            ])
            ->addSeparator('sep_billing', order: 16)
            ->extendItem('profile', static fn (array $item): array => array_merge($item, [
                'label' => 'Cuenta Personal',
            ]))
            ->removeItem('public_site')
            ->extendFooterItem('logout', ['label' => 'Cerrar Sesión'])
            ->removeFooterItem('theme_switch');

        $resolved = $registry->resolve($user);

        $keys = array_column($resolved['items'], 'key');
        $this->assertSame(['profile', 'billing', 'sep_billing', 'users', 'roles'], $keys);
        $this->assertSame('Cuenta Personal', $resolved['items'][0]['label']);
        $this->assertSame('PRO', $resolved['items'][1]['badge']['text'] ?? null);
        $this->assertSame('separator', $resolved['items'][2]['type']);

        $footerKeys = array_column($resolved['footer_items'], 'key');
        $this->assertSame(['logout'], $footerKeys);
        $this->assertSame('Cerrar Sesión', $resolved['footer_items'][0]['label']);
    }

    #[Test]
    public function permite_personalizar_resolvers_de_avatar_nombre_subtitulo_badge_y_config(): void
    {
        $user = $this->mockUsuario(
            nombres: 'María',
            correo: 'maria@example.com',
            roleName: 'SuperAdmin',
            permissions: []
        );

        $registry = new UserMenuRegistry();
        $registry
            ->resolveAvatarUsing(static fn (?Usuario $u): string => 'https://cdn.example.com/avatar.png')
            ->resolveNameUsing(static fn (?Usuario $u): string => 'Dra. ' . ($u?->nombres ?? ''))
            ->resolveSubtitleUsing(static fn (?Usuario $u): string => 'Tenant: ACME')
            ->resolveBadgeUsing(static fn (?Usuario $u): array => [
                'text' => 'VIP',
                'class' => 'kt-badge kt-badge-sm kt-badge-warning',
            ])
            ->configure([
                'menu_width' => 'w-[300px]',
                'avatar_class' => 'size-10 rounded-full border-2 border-primary shrink-0',
            ]);

        $resolved = $registry->resolve($user);

        $this->assertSame('https://cdn.example.com/avatar.png', $resolved['avatar_url']);
        $this->assertSame('Dra. María', $resolved['name']);
        $this->assertSame('Tenant: ACME', $resolved['subtitle']);
        $this->assertSame('VIP', $resolved['badge']['text'] ?? null);
        $this->assertSame('kt-badge kt-badge-sm kt-badge-warning', $resolved['badge']['class'] ?? null);
        $this->assertSame('w-[300px]', $resolved['config']['menu_width']);
    }

    #[Test]
    public function valida_placements_y_filtra_secciones_por_visibilidad(): void
    {
        $registry = new UserMenuRegistry();

        $registry->addSection(
            UserMenuRegistry::PLACEMENT_AVATAR_BADGE,
            'online_dot',
            'mi-package::online-dot',
            ['color' => 'green'],
            order: 10
        );

        $registry->addSection(
            UserMenuRegistry::PLACEMENT_HEADER_EXTRA,
            'hidden_widget',
            'mi-package::hidden',
            visible: static fn (?Usuario $u): bool => false
        );

        $resolved = $registry->resolve(null);

        $this->assertCount(1, $resolved['sections'][UserMenuRegistry::PLACEMENT_AVATAR_BADGE]);
        $this->assertSame('online_dot', $resolved['sections'][UserMenuRegistry::PLACEMENT_AVATAR_BADGE][0]['key']);
        $this->assertCount(0, $resolved['sections'][UserMenuRegistry::PLACEMENT_HEADER_EXTRA]);

        $this->expectException(InvalidArgumentException::class);
        $registry->addSection('invalid_placement', 'test', 'some.view');
    }

    #[Test]
    public function componente_blade_renderiza_extensiones_de_terceros_sin_modificar_el_framework(): void
    {
        $user = $this->mockUsuario(
            nombres: 'Lucía Pérez',
            correo: 'lucia@example.com',
            roleName: 'Admin',
            permissions: ['edicion.perfil']
        );

        $this->be($user);

        app(UserMenuRegistry::class)
            ->addItem('package_docs', [
                'label' => 'Centro de Ayuda',
                'icon' => 'ki-filled ki-question',
                'url' => 'https://docs.example.com',
                'target' => '_blank',
                'badge' => 'Nuevo',
                'order' => 25,
            ])
            ->resolveBadgeUsing(static fn (): string => 'Enterprise');

        $html = Blade::render('<x-backend.user-dropdown />');

        $this->assertStringContainsString('Lucía Pérez', $html);
        $this->assertStringContainsString('lucia@example.com', $html);
        $this->assertStringContainsString('Enterprise', $html);
        $this->assertStringContainsString('Mi Perfil', $html);
        $this->assertStringContainsString('Centro de Ayuda', $html);
        $this->assertStringContainsString('https://docs.example.com', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('Nuevo', $html);
        $this->assertStringContainsString('Modo Obscuro', $html);
        $this->assertStringContainsString('Salir', $html);
    }

    /**
     * @param array<int, string> $permissions
     */
    private function mockUsuario(string $nombres, string $correo, ?string $roleName, array $permissions): Usuario
    {
        $role = new Role();
        $role->name = $roleName ?? '';

        $roles = $roleName !== null
            ? new Collection([$role])
            : new Collection();

        /** @var Usuario&\Mockery\MockInterface $user */
        $user = Mockery::mock(Usuario::class)->makePartial();
        $user->nombres = $nombres;
        $user->correo = $correo;
        $user->setRelation('roles', $roles);

        $user->shouldReceive('getConfig')
            ->with('avatar')
            ->andReturn(null);

        $user->shouldReceive('can')
            ->andReturnUsing(static fn (string $ability): bool => in_array($ability, $permissions, true));

        $user->shouldReceive('canany')
            ->andReturnUsing(static fn (array $abilities): bool => array_intersect($abilities, $permissions) !== []);

        return $user;
    }
}
