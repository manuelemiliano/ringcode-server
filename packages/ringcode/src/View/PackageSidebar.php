<?php

declare(strict_types=1);

namespace RingCode\View;

use App\View\Components\Backend\Sidebar;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use RingCode\Support\RingCodeMenu;

final class PackageSidebar extends Sidebar
{
    public function __construct()
    {
        parent::__construct();

        $this->menu = [
            ...$this->menu,
            ...$this->visiblePackageItems(RingCodeMenu::items()),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function visiblePackageItems(array $items): array
    {
        $visible = [];
        $pendingHeading = null;

        foreach ($items as $item) {
            if (($item['type'] ?? null) === 'heading') {
                $pendingHeading = $item;

                continue;
            }

            $filtered = $this->visibleItem($item);
            if ($filtered === null) {
                continue;
            }

            if ($pendingHeading !== null) {
                $visible[] = $pendingHeading;
                $pendingHeading = null;
            }

            $visible[] = $filtered;
        }

        return $visible;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function visibleItem(array $item): ?array
    {
        $allPermissions = $item['all_permissions'] ?? null;
        if (is_array($allPermissions) && ! $this->hasAllPermissions($allPermissions)) {
            return null;
        }

        if (isset($item['submenu']) && is_array($item['submenu'])) {
            /** @var list<array<string, mixed>> $submenu */
            $submenu = $item['submenu'];
            $item['submenu'] = array_values(array_filter(
                array_map(fn (array $child): ?array => $this->visibleItem($child), $submenu),
                static fn (?array $child): bool => $child !== null,
            ));

            if ($item['submenu'] === []) {
                return null;
            }

            return $item;
        }

        $routeName = $item['route'] ?? null;
        if (! is_string($routeName) || ! $this->routeCanRenderWithoutParameters($routeName)) {
            return null;
        }

        return $item;
    }

    /**
     * @param  array<array-key, mixed>  $permissions
     */
    private function hasAllPermissions(array $permissions): bool
    {
        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! $user->can($permission)) {
                return false;
            }
        }

        return true;
    }

    private function routeCanRenderWithoutParameters(string $routeName): bool
    {
        $route = Route::getRoutes()->getByName($routeName);

        if (! $route instanceof RoutingRoute) {
            return false;
        }

        return ! str_contains($route->uri(), '{');
    }
}
