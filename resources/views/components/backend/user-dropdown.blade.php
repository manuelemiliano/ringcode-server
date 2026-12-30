<!-- User -->
<div {{ $attributes->merge(['class' => 'shrink-0']) }}
    data-kt-dropdown="true"
    data-kt-dropdown-offset="10px, 10px"
    data-kt-dropdown-offset-rtl="-20px, 10px"
    data-kt-dropdown-placement="bottom-end"
    data-kt-dropdown-placement-rtl="bottom-start"
    data-kt-dropdown-trigger="click">

    {{-- Avatar Trigger --}}
    <div class="relative cursor-pointer shrink-0" data-kt-dropdown-toggle="true">
        <img alt="{{ $config['avatar_alt'] }}"
            class="{{ $config['avatar_class'] }}"
            src="{{ $avatarUrl }}" />

        @foreach ($sections['avatar_badge'] ?? [] as $section)
            @includeIf($section['view'], array_merge($section['data'], ['user' => $user]))
        @endforeach
    </div>

    {{-- Dropdown Menu --}}
    <div class="kt-dropdown-menu {{ $config['menu_width'] }}" data-kt-dropdown-menu="true">
        {{-- User Identity Header --}}
        <div class="flex items-start px-2.5 py-1.5 gap-2">
            <img alt="{{ $config['avatar_alt'] }}"
                class="{{ $config['avatar_class'] }}"
                src="{{ $avatarUrl }}" />
            <div class="flex flex-col gap-1.5 min-w-0 flex-1">
                <span class="text-sm text-foreground font-semibold leading-none truncate" title="{{ $name }}">
                    {{ $name }}
                </span>
                <a class="text-xs text-secondary-foreground hover:text-primary font-medium leading-none truncate"
                    href="javascript:void(0)"
                    title="{{ $subtitle }}">
                    {{ $subtitle }}
                </a>
                @if ($badge !== null)
                    <span class="{{ $badge['class'] }} w-fit max-w-full h-auto py-0.5 whitespace-normal break-words text-left leading-tight">
                        {{ $badge['text'] }}
                    </span>
                @endif
            </div>
        </div>

        {{-- Header Extra Sections --}}
        @foreach ($sections['header_extra'] ?? [] as $section)
            @includeIf($section['view'], array_merge($section['data'], ['user' => $user]))
        @endforeach

        {{-- Before Items Sections --}}
        @foreach ($sections['before_items'] ?? [] as $section)
            @includeIf($section['view'], array_merge($section['data'], ['user' => $user]))
        @endforeach

        {{-- Navigation Items --}}
        @if ($items !== [] || $config['show_top_separator'] || $config['show_bottom_separator'])
            <ul class="kt-dropdown-menu-sub">
                @if ($config['show_top_separator'])
                    <li>
                        <div class="kt-dropdown-menu-separator"></div>
                    </li>
                @endif

                @foreach ($items as $item)
                    @if ($item['type'] === 'separator')
                        <li>
                            <div class="kt-dropdown-menu-separator"></div>
                        </li>
                    @elseif ($item['type'] === 'view' && $item['view'] !== null)
                        @includeIf($item['view'], array_merge($item['data'], ['user' => $user, 'item' => $item]))
                    @else
                        <li>
                            <a
                                class="kt-dropdown-menu-link{{ isset($item['attributes']['class']) ? ' ' . $item['attributes']['class'] : '' }}"
                                href="{{ $item['url'] }}"
                                @if ($item['target'] !== null) target="{{ $item['target'] }}" @endif
                                @foreach ($item['attributes'] as $attrKey => $attrValue)
                                    @if ($attrKey !== 'class')
                                        {{ $attrKey }}="{{ $attrValue }}"
                                    @endif
                                @endforeach
                            >
                                @if ($item['icon'] !== null)
                                    <i class="{{ $item['icon'] }}"></i>
                                @endif
                                {{ $item['label'] }}
                                @if ($item['badge'] !== null)
                                    <span class="ms-auto {{ $item['badge']['class'] }}">
                                        {{ $item['badge']['text'] }}
                                    </span>
                                @endif
                            </a>
                        </li>
                    @endif
                @endforeach

                @if ($config['show_bottom_separator'])
                    <li>
                        <div class="kt-dropdown-menu-separator"></div>
                    </li>
                @endif
            </ul>
        @endif

        {{-- After Items Sections --}}
        @foreach ($sections['after_items'] ?? [] as $section)
            @includeIf($section['view'], array_merge($section['data'], ['user' => $user]))
        @endforeach

        {{-- Inline Slot (opcional) --}}
        @if (isset($slot) && ! $slot->isEmpty())
            {{ $slot }}
        @endif

        {{-- Footer Controls --}}
        @if ($footerItems !== [] || ! empty($sections['footer_before']) || ! empty($sections['footer_after']))
            <div class="px-2.5 pt-1.5 mb-2.5 flex flex-col gap-3.5">
                @foreach ($sections['footer_before'] ?? [] as $section)
                    @includeIf($section['view'], array_merge($section['data'], ['user' => $user]))
                @endforeach

                @foreach ($footerItems as $footerItem)
                    @if ($footerItem['type'] === 'theme_switch')
                        <div class="flex items-center gap-2 justify-between">
                            <span class="flex items-center gap-2">
                                @if ($footerItem['icon'] !== null)
                                    <i class="{{ $footerItem['icon'] }} text-base text-muted-foreground"></i>
                                @endif
                                <span class="font-medium text-2sm">
                                    {{ $footerItem['label'] }}
                                </span>
                            </span>
                            <input class="kt-switch"
                                data-kt-theme-switch-state="dark"
                                data-kt-theme-switch-toggle="true"
                                name="check"
                                type="checkbox"
                                value="1" />
                        </div>
                    @elseif ($footerItem['type'] === 'logout')
                        <form id="{{ $footerItem['attributes']['id'] ?? 'logout-form' }}"
                            action="{{ $footerItem['url'] }}"
                            method="POST">
                            @csrf
                            <button type="submit" class="kt-btn kt-btn-outline justify-center w-full">
                                {{ $footerItem['label'] }}
                            </button>
                        </form>
                    @elseif ($footerItem['type'] === 'view' && $footerItem['view'] !== null)
                        @includeIf($footerItem['view'], array_merge($footerItem['data'], ['user' => $user, 'item' => $footerItem]))
                    @endif
                @endforeach

                @foreach ($sections['footer_after'] ?? [] as $section)
                    @includeIf($section['view'], array_merge($section['data'], ['user' => $user]))
                @endforeach
            </div>
        @endif
    </div>
</div>
<!-- End of User -->
