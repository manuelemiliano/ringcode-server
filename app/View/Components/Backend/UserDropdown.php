<?php

declare(strict_types=1);

namespace App\View\Components\Backend;

use App\Models\Usuario;
use App\Services\Navigation\UserMenuRegistry;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

/**
 * @phpstan-import-type BadgeDefinition from UserMenuRegistry
 * @phpstan-import-type DropdownConfig from UserMenuRegistry
 * @phpstan-import-type ResolvedFooterItem from UserMenuRegistry
 * @phpstan-import-type ResolvedMenuItem from UserMenuRegistry
 * @phpstan-import-type ResolvedSection from UserMenuRegistry
 */
class UserDropdown extends Component
{
    public ?Usuario $user;

    public string $avatarUrl;

    public string $name;

    public string $subtitle;

    /** @var BadgeDefinition|null */
    public ?array $badge;

    /** @var DropdownConfig */
    public array $config;

    /** @var array<int, ResolvedMenuItem> */
    public array $items;

    /** @var array<int, ResolvedFooterItem> */
    public array $footerItems;

    /** @var array<string, array<int, ResolvedSection>> */
    public array $sections;

    public function __construct(?UserMenuRegistry $registry = null, ?Usuario $user = null)
    {
        $menuRegistry = $registry ?? app(UserMenuRegistry::class);

        $authUser = $user;
        if (! $authUser instanceof Usuario) {
            $authenticated = Auth::user();
            $authUser = $authenticated instanceof Usuario ? $authenticated : null;
        }

        $resolved = $menuRegistry->resolve($authUser);

        $this->user = $resolved['user'];
        $this->avatarUrl = $resolved['avatar_url'];
        $this->name = $resolved['name'];
        $this->subtitle = $resolved['subtitle'];
        $this->badge = $resolved['badge'];
        $this->config = $resolved['config'];
        $this->items = $resolved['items'];
        $this->footerItems = $resolved['footer_items'];
        $this->sections = $resolved['sections'];
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.backend.user-dropdown');
    }
}
