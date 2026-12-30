<?php

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Models\Usuario;
use Closure;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Registro extensible del menú de usuario (avatar, badge, enlaces y controles del pie)
 * en la barra superior del backend.
 *
 * Permite a packages de terceros agregar, modificar o remover elementos, secciones Blade,
 * controles del pie y resolvers de avatar/nombre/subtítulo/badge desde su ServiceProvider
 * sin modificar los archivos del framework base.
 *
 * @phpstan-type BadgeDefinition array{text: string, class: string}
 * @phpstan-type RawMenuItem array{
 *     key: string,
 *     type: 'link'|'separator'|'view',
 *     label?: string,
 *     icon?: string|null,
 *     route?: string|null,
 *     route_params?: array<string, mixed>,
 *     url?: string|null,
 *     target?: string|null,
 *     permission?: string|null,
 *     any_permission?: array<int, string>,
 *     visible?: bool|Closure(?Usuario): bool,
 *     badge?: string|array{text: string, class?: string}|Closure(?Usuario): (string|array{text: string, class?: string}|null)|null,
 *     view?: string|null,
 *     data?: array<string, mixed>,
 *     attributes?: array<string, string>,
 *     order: int,
 *     _seq?: int
 * }
 * @phpstan-type ResolvedMenuItem array{
 *     key: string,
 *     type: 'link'|'separator'|'view',
 *     label: string,
 *     icon: string|null,
 *     url: string,
 *     target: string|null,
 *     badge: BadgeDefinition|null,
 *     view: string|null,
 *     data: array<string, mixed>,
 *     attributes: array<string, string>,
 *     order: int
 * }
 * @phpstan-type RawSection array{
 *     key: string,
 *     view: string,
 *     data: array<string, mixed>,
 *     permission: string|null,
 *     any_permission: array<int, string>,
 *     visible: bool|Closure(?Usuario): bool,
 *     order: int,
 *     _seq: int
 * }
 * @phpstan-type ResolvedSection array{
 *     key: string,
 *     view: string,
 *     data: array<string, mixed>,
 *     order: int
 * }
 * @phpstan-type RawFooterItem array{
 *     key: string,
 *     type: 'theme_switch'|'logout'|'view',
 *     label?: string,
 *     icon?: string|null,
 *     route?: string|null,
 *     route_params?: array<string, mixed>,
 *     url?: string|null,
 *     view?: string|null,
 *     data?: array<string, mixed>,
 *     permission?: string|null,
 *     any_permission?: array<int, string>,
 *     visible?: bool|Closure(?Usuario): bool,
 *     attributes?: array<string, string>,
 *     order: int,
 *     _seq?: int
 * }
 * @phpstan-type ResolvedFooterItem array{
 *     key: string,
 *     type: 'theme_switch'|'logout'|'view',
 *     label: string,
 *     icon: string|null,
 *     url: string,
 *     view: string|null,
 *     data: array<string, mixed>,
 *     attributes: array<string, string>,
 *     order: int
 * }
 * @phpstan-type DropdownConfig array{
 *     menu_width: string,
 *     avatar_class: string,
 *     avatar_alt: string,
 *     show_badge: bool,
 *     show_top_separator: bool,
 *     show_bottom_separator: bool
 * }
 * @phpstan-type ResolvedUserMenu array{
 *     user: Usuario|null,
 *     avatar_url: string,
 *     name: string,
 *     subtitle: string,
 *     badge: BadgeDefinition|null,
 *     config: DropdownConfig,
 *     items: array<int, ResolvedMenuItem>,
 *     footer_items: array<int, ResolvedFooterItem>,
 *     sections: array<string, array<int, ResolvedSection>>
 * }
 */
class UserMenuRegistry
{
    public const PLACEMENT_AVATAR_BADGE = 'avatar_badge';
    public const PLACEMENT_HEADER_EXTRA = 'header_extra';
    public const PLACEMENT_BEFORE_ITEMS = 'before_items';
    public const PLACEMENT_AFTER_ITEMS = 'after_items';
    public const PLACEMENT_FOOTER_BEFORE = 'footer_before';
    public const PLACEMENT_FOOTER_AFTER = 'footer_after';

    /**
     * @var array<int, string>
     */
    public const VALID_PLACEMENTS = [
        self::PLACEMENT_AVATAR_BADGE,
        self::PLACEMENT_HEADER_EXTRA,
        self::PLACEMENT_BEFORE_ITEMS,
        self::PLACEMENT_AFTER_ITEMS,
        self::PLACEMENT_FOOTER_BEFORE,
        self::PLACEMENT_FOOTER_AFTER,
    ];

    /** @var array<string, RawMenuItem> */
    private array $items = [];

    /** @var array<string, RawFooterItem> */
    private array $footerItems = [];

    /** @var array<string, array<string, RawSection>> */
    private array $sections = [];

    /** @var DropdownConfig */
    private array $config;

    /** @var (Closure(?Usuario): string)|null */
    private ?Closure $avatarResolver = null;

    /** @var (Closure(?Usuario): string)|null */
    private ?Closure $nameResolver = null;

    /** @var (Closure(?Usuario): string)|null */
    private ?Closure $subtitleResolver = null;

    /** @var (Closure(?Usuario): (string|array{text: string, class?: string}|null))|null */
    private ?Closure $badgeResolver = null;

    private int $sequence = 0;

    public function __construct(bool $withDefaults = true)
    {
        $this->config = $this->defaultConfig();
        $this->initSections();

        if ($withDefaults) {
            $this->registerDefaults();
        }
    }

    /**
     * Reinicia el registro a su estado inicial.
     */
    public function reset(bool $withDefaults = true): self
    {
        $this->items = [];
        $this->footerItems = [];
        $this->config = $this->defaultConfig();
        $this->avatarResolver = null;
        $this->nameResolver = null;
        $this->subtitleResolver = null;
        $this->badgeResolver = null;
        $this->sequence = 0;
        $this->initSections();

        if ($withDefaults) {
            $this->registerDefaults();
        }

        return $this;
    }

    /**
     * Registra los elementos base del framework.
     */
    public function registerDefaults(): self
    {
        $this->addItem('profile', [
            'label' => 'Mi Perfil',
            'icon' => 'ki-filled ki-badge',
            'route' => 'profile.edit',
            'permission' => 'edicion.perfil',
            'order' => 10,
        ]);

        $this->addItem('users', [
            'label' => 'Control de Usuarios',
            'icon' => 'ki-filled ki-profile-circle',
            'route' => 'admin.users.index',
            'permission' => 'users.view',
            'order' => 20,
        ]);

        $this->addItem('roles', [
            'label' => 'Roles y Permisos',
            'icon' => 'ki-filled ki-message-programming',
            'route' => 'admin.roles.index',
            'permission' => 'roles.view',
            'order' => 30,
        ]);

        $this->addItem('public_site', [
            'label' => 'Sitio Público',
            'icon' => 'ki-filled ki-message-programming',
            'route' => 'public.index',
            'visible' => static fn (): bool => Route::has('public.index'),
            'order' => 40,
        ]);

        $this->addFooterItem('theme_switch', [
            'type' => 'theme_switch',
            'label' => 'Modo Obscuro',
            'icon' => 'ki-filled ki-moon',
            'order' => 10,
        ]);

        $this->addFooterItem('logout', [
            'type' => 'logout',
            'label' => 'Salir',
            'route' => 'logout',
            'order' => 100,
        ]);

        return $this;
    }

    /**
     * Configura opciones visuales del dropdown y avatar.
     *
     * @param array{
     *     menu_width?: string,
     *     avatar_class?: string,
     *     avatar_alt?: string,
     *     show_badge?: bool,
     *     show_top_separator?: bool,
     *     show_bottom_separator?: bool
     * } $options
     */
    public function configure(array $options): self
    {
        $this->config = array_merge($this->config, $options);

        return $this;
    }

    /**
     * Agrega o reemplaza un elemento en la lista principal del menú.
     *
     * @param array{
     *     type?: 'link'|'separator'|'view',
     *     label?: string,
     *     icon?: string|null,
     *     route?: string|null,
     *     route_params?: array<string, mixed>,
     *     url?: string|null,
     *     target?: string|null,
     *     permission?: string|null,
     *     any_permission?: array<int, string>,
     *     visible?: bool|Closure(?Usuario): bool,
     *     badge?: string|array{text: string, class?: string}|Closure(?Usuario): (string|array{text: string, class?: string}|null)|null,
     *     view?: string|null,
     *     data?: array<string, mixed>,
     *     attributes?: array<string, string>,
     *     order?: int
     * } $definition
     */
    public function addItem(string $key, array $definition): self
    {
        $this->items[$key] = [
            'key' => $key,
            'type' => $definition['type'] ?? 'link',
            'label' => $definition['label'] ?? '',
            'icon' => $definition['icon'] ?? null,
            'route' => $definition['route'] ?? null,
            'route_params' => $definition['route_params'] ?? [],
            'url' => $definition['url'] ?? null,
            'target' => $definition['target'] ?? null,
            'permission' => $definition['permission'] ?? null,
            'any_permission' => $definition['any_permission'] ?? [],
            'visible' => $definition['visible'] ?? true,
            'badge' => $definition['badge'] ?? null,
            'view' => $definition['view'] ?? null,
            'data' => $definition['data'] ?? [],
            'attributes' => $definition['attributes'] ?? [],
            'order' => $definition['order'] ?? 50,
            '_seq' => $this->nextSequence(),
        ];

        return $this;
    }

    /**
     * Agrega un separador dentro de la lista de enlaces del menú.
     *
     * @param bool|Closure(?Usuario): bool $visible
     */
    public function addSeparator(string $key, int $order = 50, bool|Closure $visible = true): self
    {
        return $this->addItem($key, [
            'type' => 'separator',
            'order' => $order,
            'visible' => $visible,
        ]);
    }

    /**
     * Agrega una vista Blade personalizada como elemento del menú.
     *
     * @param array<string, mixed> $data
     * @param array<int, string> $anyPermission
     * @param bool|Closure(?Usuario): bool $visible
     */
    public function addViewItem(
        string $key,
        string $view,
        array $data = [],
        int $order = 50,
        ?string $permission = null,
        array $anyPermission = [],
        bool|Closure $visible = true,
    ): self {
        return $this->addItem($key, [
            'type' => 'view',
            'view' => $view,
            'data' => $data,
            'order' => $order,
            'permission' => $permission,
            'any_permission' => $anyPermission,
            'visible' => $visible,
        ]);
    }

    /**
     * Modifica un elemento existente por su clave (array parcial o Closure).
     *
     * @param array<string, mixed>|Closure(RawMenuItem): array<string, mixed> $changes
     */
    public function extendItem(string $key, array|Closure $changes): self
    {
        if (! isset($this->items[$key])) {
            return $this;
        }

        $current = $this->items[$key];
        $updated = $changes instanceof Closure ? $changes($current) : array_merge($current, $changes);

        $updated['key'] = $key;
        $updated['_seq'] = $current['_seq'] ?? $this->nextSequence();

        /** @var RawMenuItem $normalized */
        $normalized = $updated;
        $this->items[$key] = $normalized;

        return $this;
    }

    /**
     * Elimina un elemento del menú por su clave.
     */
    public function removeItem(string $key): self
    {
        unset($this->items[$key]);

        return $this;
    }

    public function hasItem(string $key): bool
    {
        return isset($this->items[$key]);
    }

    /**
     * Agrega o reemplaza un control en el pie del menú.
     *
     * @param array{
     *     type?: 'theme_switch'|'logout'|'view',
     *     label?: string,
     *     icon?: string|null,
     *     route?: string|null,
     *     route_params?: array<string, mixed>,
     *     url?: string|null,
     *     view?: string|null,
     *     data?: array<string, mixed>,
     *     permission?: string|null,
     *     any_permission?: array<int, string>,
     *     visible?: bool|Closure(?Usuario): bool,
     *     attributes?: array<string, string>,
     *     order?: int
     * } $definition
     */
    public function addFooterItem(string $key, array $definition): self
    {
        $this->footerItems[$key] = [
            'key' => $key,
            'type' => $definition['type'] ?? 'view',
            'label' => $definition['label'] ?? '',
            'icon' => $definition['icon'] ?? null,
            'route' => $definition['route'] ?? null,
            'route_params' => $definition['route_params'] ?? [],
            'url' => $definition['url'] ?? null,
            'view' => $definition['view'] ?? null,
            'data' => $definition['data'] ?? [],
            'permission' => $definition['permission'] ?? null,
            'any_permission' => $definition['any_permission'] ?? [],
            'visible' => $definition['visible'] ?? true,
            'attributes' => $definition['attributes'] ?? [],
            'order' => $definition['order'] ?? 50,
            '_seq' => $this->nextSequence(),
        ];

        return $this;
    }

    /**
     * Modifica un control existente del pie del menú.
     *
     * @param array<string, mixed>|Closure(RawFooterItem): array<string, mixed> $changes
     */
    public function extendFooterItem(string $key, array|Closure $changes): self
    {
        if (! isset($this->footerItems[$key])) {
            return $this;
        }

        $current = $this->footerItems[$key];
        $updated = $changes instanceof Closure ? $changes($current) : array_merge($current, $changes);

        $updated['key'] = $key;
        $updated['_seq'] = $current['_seq'] ?? $this->nextSequence();

        /** @var RawFooterItem $normalized */
        $normalized = $updated;
        $this->footerItems[$key] = $normalized;

        return $this;
    }

    /**
     * Elimina un control del pie del menú.
     */
    public function removeFooterItem(string $key): self
    {
        unset($this->footerItems[$key]);

        return $this;
    }

    public function hasFooterItem(string $key): bool
    {
        return isset($this->footerItems[$key]);
    }

    /**
     * Registra una vista Blade en un punto de extensión (slot) del componente.
     *
     * @param array<string, mixed> $data
     * @param array<int, string> $anyPermission
     * @param bool|Closure(?Usuario): bool $visible
     */
    public function addSection(
        string $placement,
        string $key,
        string $view,
        array $data = [],
        int $order = 50,
        ?string $permission = null,
        array $anyPermission = [],
        bool|Closure $visible = true,
    ): self {
        $this->assertValidPlacement($placement);

        $this->sections[$placement][$key] = [
            'key' => $key,
            'view' => $view,
            'data' => $data,
            'permission' => $permission,
            'any_permission' => $anyPermission,
            'visible' => $visible,
            'order' => $order,
            '_seq' => $this->nextSequence(),
        ];

        return $this;
    }

    /**
     * Elimina una vista registrada en un punto de extensión.
     */
    public function removeSection(string $placement, string $key): self
    {
        $this->assertValidPlacement($placement);
        unset($this->sections[$placement][$key]);

        return $this;
    }

    /**
     * Define un resolver personalizado para la URL del avatar del usuario.
     *
     * @param Closure(?Usuario): string $resolver
     */
    public function resolveAvatarUsing(Closure $resolver): self
    {
        $this->avatarResolver = $resolver;

        return $this;
    }

    /**
     * Define un resolver personalizado para el nombre mostrado del usuario.
     *
     * @param Closure(?Usuario): string $resolver
     */
    public function resolveNameUsing(Closure $resolver): self
    {
        $this->nameResolver = $resolver;

        return $this;
    }

    /**
     * Define un resolver personalizado para el subtítulo (correo por defecto) del usuario.
     *
     * @param Closure(?Usuario): string $resolver
     */
    public function resolveSubtitleUsing(Closure $resolver): self
    {
        $this->subtitleResolver = $resolver;

        return $this;
    }

    /**
     * Define un resolver personalizado para el badge junto al usuario (rol por defecto).
     *
     * @param Closure(?Usuario): (string|array{text: string, class?: string}|null) $resolver
     */
    public function resolveBadgeUsing(Closure $resolver): self
    {
        $this->badgeResolver = $resolver;

        return $this;
    }

    /**
     * Resuelve el estado completo del menú de usuario listo para renderizar.
     *
     * @return ResolvedUserMenu
     */
    public function resolve(?Usuario $user): array
    {
        return [
            'user' => $user,
            'avatar_url' => $this->resolveAvatar($user),
            'name' => $this->resolveName($user),
            'subtitle' => $this->resolveSubtitle($user),
            'badge' => $this->config['show_badge'] ? $this->resolveBadge($user) : null,
            'config' => $this->config,
            'items' => $this->resolveItems($user),
            'footer_items' => $this->resolveFooterItems($user),
            'sections' => $this->resolveSections($user),
        ];
    }

    /**
     * @return DropdownConfig
     */
    private function defaultConfig(): array
    {
        return [
            'menu_width' => 'w-[250px]',
            'avatar_class' => 'size-9 rounded-full border-2 border-green-500 shrink-0',
            'avatar_alt' => '',
            'show_badge' => true,
            'show_top_separator' => true,
            'show_bottom_separator' => true,
        ];
    }

    private function initSections(): void
    {
        $this->sections = [];
        foreach (self::VALID_PLACEMENTS as $placement) {
            $this->sections[$placement] = [];
        }
    }

    private function assertValidPlacement(string $placement): void
    {
        if (! in_array($placement, self::VALID_PLACEMENTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Placement "%s" no válido para UserMenuRegistry. Valores permitidos: %s.',
                $placement,
                implode(', ', self::VALID_PLACEMENTS)
            ));
        }
    }

    private function nextSequence(): int
    {
        return ++$this->sequence;
    }

    private function resolveAvatar(?Usuario $user): string
    {
        if ($this->avatarResolver !== null) {
            return ($this->avatarResolver)($user);
        }

        if ($user instanceof Usuario) {
            $avatar = $user->getConfig('avatar');
            if (is_string($avatar) && $avatar !== '') {
                return Storage::url($avatar);
            }
        }

        return asset('assets/media/avatars/blank.png');
    }

    private function resolveName(?Usuario $user): string
    {
        if ($this->nameResolver !== null) {
            return ($this->nameResolver)($user);
        }

        $oldName = old('nombres');
        if (is_string($oldName) && $oldName !== '') {
            return $oldName;
        }

        return $user instanceof Usuario ? (string) $user->nombres : '';
    }

    private function resolveSubtitle(?Usuario $user): string
    {
        if ($this->subtitleResolver !== null) {
            return ($this->subtitleResolver)($user);
        }

        $oldEmail = old('correo');
        if (is_string($oldEmail) && $oldEmail !== '') {
            return $oldEmail;
        }

        return $user instanceof Usuario ? (string) $user->correo : '';
    }

    /**
     * @return BadgeDefinition|null
     */
    private function resolveBadge(?Usuario $user): ?array
    {
        if ($this->badgeResolver !== null) {
            return $this->normalizeBadge(($this->badgeResolver)($user));
        }

        $roleName = 'Sin Rol';
        if ($user instanceof Usuario) {
            $firstRole = $user->roles->first();
            if ($firstRole !== null && $firstRole->name !== '') {
                $roleName = $firstRole->name;
            }
        }

        return [
            'text' => $roleName,
            'class' => 'kt-badge kt-badge-sm kt-badge-primary kt-badge-outline',
        ];
    }

    /**
     * @param string|array{text: string, class?: string}|null $badge
     * @return BadgeDefinition|null
     */
    private function normalizeBadge(string|array|null $badge): ?array
    {
        if ($badge === null) {
            return null;
        }

        if (is_string($badge)) {
            if ($badge === '') {
                return null;
            }

            return [
                'text' => $badge,
                'class' => 'kt-badge kt-badge-sm kt-badge-primary kt-badge-outline',
            ];
        }

        if ($badge['text'] === '') {
            return null;
        }

        return [
            'text' => $badge['text'],
            'class' => $badge['class'] ?? 'kt-badge kt-badge-sm kt-badge-primary kt-badge-outline',
        ];
    }

    /**
     * @return array<int, ResolvedMenuItem>
     */
    private function resolveItems(?Usuario $user): array
    {
        $rawItems = array_values($this->items);
        usort($rawItems, static function (array $a, array $b): int {
            return ($a['order'] <=> $b['order']) ?: (($a['_seq'] ?? 0) <=> ($b['_seq'] ?? 0));
        });

        $resolved = [];
        foreach ($rawItems as $item) {
            if (! $this->isVisible($user, $item['permission'] ?? null, $item['any_permission'] ?? [], $item['visible'] ?? true)) {
                continue;
            }

            $badgeRaw = $item['badge'] ?? null;
            if ($badgeRaw instanceof Closure) {
                $badgeRaw = $badgeRaw($user);
            }

            $resolved[] = [
                'key' => $item['key'],
                'type' => $item['type'],
                'label' => $item['label'] ?? '',
                'icon' => $item['icon'] ?? null,
                'url' => $this->resolveUrl($item['route'] ?? null, $item['route_params'] ?? [], $item['url'] ?? null),
                'target' => $item['target'] ?? null,
                'badge' => $this->normalizeBadge($badgeRaw),
                'view' => $item['view'] ?? null,
                'data' => $item['data'] ?? [],
                'attributes' => $item['attributes'] ?? [],
                'order' => $item['order'],
            ];
        }

        return $resolved;
    }

    /**
     * @return array<int, ResolvedFooterItem>
     */
    private function resolveFooterItems(?Usuario $user): array
    {
        $rawItems = array_values($this->footerItems);
        usort($rawItems, static function (array $a, array $b): int {
            return ($a['order'] <=> $b['order']) ?: (($a['_seq'] ?? 0) <=> ($b['_seq'] ?? 0));
        });

        $resolved = [];
        foreach ($rawItems as $item) {
            if (! $this->isVisible($user, $item['permission'] ?? null, $item['any_permission'] ?? [], $item['visible'] ?? true)) {
                continue;
            }

            $resolved[] = [
                'key' => $item['key'],
                'type' => $item['type'],
                'label' => $item['label'] ?? '',
                'icon' => $item['icon'] ?? null,
                'url' => $this->resolveUrl($item['route'] ?? null, $item['route_params'] ?? [], $item['url'] ?? null),
                'view' => $item['view'] ?? null,
                'data' => $item['data'] ?? [],
                'attributes' => $item['attributes'] ?? [],
                'order' => $item['order'],
            ];
        }

        return $resolved;
    }

    /**
     * @return array<string, array<int, ResolvedSection>>
     */
    private function resolveSections(?Usuario $user): array
    {
        $resolved = [];

        foreach ($this->sections as $placement => $entries) {
            $rawSections = array_values($entries);
            usort($rawSections, static function (array $a, array $b): int {
                return ($a['order'] <=> $b['order']) ?: ($a['_seq'] <=> $b['_seq']);
            });

            $placementItems = [];
            foreach ($rawSections as $section) {
                if (! $this->isVisible($user, $section['permission'], $section['any_permission'], $section['visible'])) {
                    continue;
                }

                $placementItems[] = [
                    'key' => $section['key'],
                    'view' => $section['view'],
                    'data' => $section['data'],
                    'order' => $section['order'],
                ];
            }

            $resolved[$placement] = $placementItems;
        }

        return $resolved;
    }

    /**
     * @param array<int, string> $anyPermission
     * @param bool|Closure(?Usuario): bool $visible
     */
    private function isVisible(?Usuario $user, ?string $permission, array $anyPermission, bool|Closure $visible): bool
    {
        if ($visible instanceof Closure) {
            if (! $visible($user)) {
                return false;
            }
        } elseif (! $visible) {
            return false;
        }

        if ($permission !== null) {
            if (! $user instanceof Usuario || ! $user->can($permission)) {
                return false;
            }
        }

        if ($anyPermission !== []) {
            if (! $user instanceof Usuario || ! $user->canany($anyPermission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $routeParams
     */
    private function resolveUrl(?string $route, array $routeParams, ?string $url): string
    {
        if ($route !== null && $route !== '' && Route::has($route)) {
            return route($route, $routeParams);
        }

        if ($url !== null && $url !== '') {
            return $url;
        }

        return 'javascript:void(0)';
    }
}
