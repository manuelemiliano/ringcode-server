@props(['item', 'currentRoute', 'level' => 1])

@php
    $hasSubmenu = isset($item['submenu']);
    
    // 1. Lógica de Activo
    $isActive = false;
    if (isset($item['route']) && $item['route'] === $currentRoute) {
        $isActive = true;
    } elseif (isset($item['active_prefixes'])) {
        $isActive = \Illuminate\Support\Str::startsWith($currentRoute, $item['active_prefixes']);
    }

    // 2. CONFIGURACIÓN DE ESTILOS
    // Convertimos a entero por seguridad
    $styles = match ((int)$level) {
        1 => [
            'link_gap'      => 'gap-[10px]',
            'link_padding'  => 'py-[6px]',
            'font'          => 'text-sm font-medium',
            'bullet'        => false, 
            'submenu_wrap'  => 'gap-1 ps-[10px] relative before:absolute before:start-[20px] before:top-0 before:bottom-0 before:border-s before:border-border',
        ],
        2 => [
            'link_gap'      => 'gap-[14px]',
            'link_padding'  => 'py-[8px]',
            'font'          => 'text-2sm font-normal',
            'bullet'        => true,
            'submenu_wrap'  => 'gap-1 relative before:absolute before:start-[32px] ps-[22px] before:top-0 before:bottom-0 before:border-s before:border-border',
        ],
        3 => [
            'link_gap'      => 'gap-[5px]',
            'link_padding'  => 'py-[8px]',
            'font'          => 'text-2sm font-normal',
            'bullet'        => true,
            'submenu_wrap'  => 'gap-1 relative before:absolute before:start-[18px] ps-[14px] before:top-0 before:bottom-0 before:border-s before:border-border',
        ],
        default => [
            'link_gap'      => 'gap-[5px]',
            'link_padding'  => 'py-[8px]',
            'font'          => 'text-2sm font-normal',
            'bullet'        => true,
            'submenu_wrap'  => '', 
        ],
    };

    // 3. CLASE DEL WRAPPER PADRE
    // Aquí es donde se define si el item está "active" o "here show".
    // El CSS del bullet de abajo reaccionará a ESTA clase.
    $wrapperActiveClass = '';
    if ($isActive) {
        $wrapperActiveClass = $hasSubmenu ? 'here show' : 'active';
    }
    
    // Estilos extra para el enlace activo
    $linkActiveStyle = $isActive && !$hasSubmenu 
        ? 'kt-menu-item-active:bg-accent/60 dark:menu-item-active:border-border kt-menu-item-active:rounded-lg' 
        : '';
    
    $textActiveColor = $isActive 
        ? ($level === 1 ? 'kt-menu-item-active:text-primary' : 'kt-menu-item-active:text-primary kt-menu-item-active:font-semibold') 
        : '';
@endphp

<div class="kt-menu-item {{ $hasSubmenu ? 'kt-menu-item-accordion' : '' }} {{ $wrapperActiveClass }}" 
     data-kt-menu-item-toggle="accordion" 
     data-kt-menu-item-trigger="click">

    {{-- ENLACE --}}
    <a class="kt-menu-link border border-transparent flex items-center grow cursor-pointer ps-[10px] pe-[10px] 
              {{ $styles['link_gap'] }} 
              {{ $styles['link_padding'] }}
              {{ $linkActiveStyle }} 
              hover:bg-accent/60 hover:rounded-lg" 
       href="{{ $hasSubmenu ? '#' : route($item['route']) }}" tabindex="0">
        
        {{-- ICONO O BULLET --}}
        @if(!$styles['bullet'] && isset($item['icon']))
            <span class="kt-menu-icon items-start text-muted-foreground w-[20px]">
                <i class="ki-filled {{ $item['icon'] }} text-lg"></i>
            </span>
        @else
            {{-- CORRECCIÓN AQUÍ: Usamos las clases reactivas de Metronic --}}
            <span class="kt-menu-bullet flex w-[6px] -start-[3px] rtl:start-0 relative before:absolute before:top-0 before:size-[6px] before:rounded-full rtl:before:translate-x-1/2 before:-translate-y-1/2 
                         kt-menu-item-active:before:bg-primary kt-menu-item-hover:before:bg-primary">
            </span>
        @endif

        {{-- TÍTULO --}}
        <span class="kt-menu-title {{ $styles['font'] }} text-foreground {{ $textActiveColor }} kt-menu-link-hover:!text-primary">
            {{ $item['title'] }}
        </span>

        {{-- FLECHA --}}
        @if($hasSubmenu)
            <span class="kt-menu-arrow text-muted-foreground w-[20px] shrink-0 justify-end ms-1 me-[-10px]">
                <span class="inline-flex kt-menu-item-show:hidden"><i class="ki-filled ki-plus text-[11px]"></i></span>
                <span class="hidden kt-menu-item-show:inline-flex"><i class="ki-filled ki-minus text-[11px]"></i></span>
            </span>
        @endif
    </a>

    {{-- SUBMENÚ --}}
    @if($hasSubmenu)
        <div class="kt-menu-accordion {{ $styles['submenu_wrap'] }}">
            @foreach($item['submenu'] as $subItem)
                @php
                    $showSub = true;
                    if (isset($subItem['permission'])) $showSub = auth()->user()->can($subItem['permission']);
                    elseif (isset($subItem['any_permission'])) $showSub = auth()->user()->canany($subItem['any_permission']);
                @endphp

                @if($showSub)
                    {{-- IMPORTANTE: Pasar el nivel como entero --}}
                    <x-backend.sidebar-item :item="$subItem" :current-route="$currentRoute" :level="$level + 1" />
                @endif
            @endforeach
        </div>
    @endif

</div>