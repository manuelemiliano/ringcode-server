<div class="kt-sidebar bg-background border-e border-e-border fixed z-20 hidden lg:flex flex-col items-stretch shrink-0 [--kt-drawer-enable:true] lg:[--kt-drawer-enable:false]" 
     data-kt-drawer="true" data-kt-drawer-class="kt-drawer kt-drawer-start top-0 bottom-0" 
     id="sidebar">
    
    <div class="kt-sidebar-header hidden lg:flex items-center relative justify-between px-3 lg:px-6 shrink-0" id="sidebar_header">
        <a class="dark:hidden" href="{{ route('administracion.index') }}">
            <img class="default-logo min-h-[34px] max-w-none" style="height: 34px; width: auto;" src="{{ $logos['light'] ?? asset('assets/media/app/default-logo.svg') }}" alt="{{ config('app.name') }}">
            <img class="small-logo min-h-[34px] max-w-none" src="{{ asset('assets/media/app/mini-logo.svg') }}">
        </a>
        <a class="hidden dark:block" href="{{ route('administracion.index') }}">
            <img class="default-logo min-h-[34px] max-w-none" style="height: 34px; width: auto;" src="{{ $logos['dark'] ?? asset('assets/media/app/default-logo-dark.svg') }}" alt="{{ config('app.name') }}">
            <img class="small-logo min-h-[34px] max-w-none" src="{{ asset('assets/media/app/mini-logo.svg') }}">
        </a>
        <button class="kt-btn kt-btn-outline kt-btn-icon size-[30px] absolute start-full top-2/4 -translate-x-2/4 -translate-y-2/4 rtl:translate-x-2/4" 
                data-kt-toggle="body" data-kt-toggle-class="kt-sidebar-collapse" id="sidebar_toggle">
            <i class="ki-filled ki-black-left-line kt-toggle-active:rotate-180 transition-all duration-300 rtl:translate rtl:rotate-180 rtl:kt-toggle-active:rotate-0"></i>
        </button>
    </div>

    <div class="kt-sidebar-content flex grow shrink-0 py-5 pe-2" id="sidebar_content">
        <div class="kt-scrollable-y-hover grow shrink-0 flex ps-2 lg:ps-5 pe-1 lg:pe-3" 
             data-kt-scrollable="true" data-kt-scrollable-dependencies="#sidebar_header" 
             data-kt-scrollable-height="auto" data-kt-scrollable-wrappers="#sidebar_content" 
             id="sidebar_scrollable">
            
            <div class="kt-menu flex flex-col grow gap-1" data-kt-menu="true" data-kt-menu-accordion-expand-all="false" id="sidebar_menu">
                
                @foreach($menu as $item)
                    {{-- Lógica de visualización basada en permisos --}}
                    @php
                        $showItem = true;
                        if (isset($item['permission'])) {
                            $showItem = auth()->user()->can($item['permission']);
                        } elseif (isset($item['any_permission'])) {
                            $showItem = auth()->user()->canany($item['any_permission']);
                        }
                    @endphp

                    @if($showItem)
                        @if(isset($item['type']) && $item['type'] === 'heading')
                            {{-- HEADINGS --}}
                            <div class="kt-menu-item pt-2.25 pb-px">
                                <span class="kt-menu-heading uppercase text-xs font-medium text-muted-foreground ps-[10px] pe-[10px]">
                                    {{ $item['title'] }}
                                </span>
                            </div>
                        @else
                            {{-- MENU ITEMS (Recursivos) --}}
                            <x-backend.sidebar-item :item="$item" :current-route="$currentRoute" level="1" />
                        @endif
                    @endif
                @endforeach

            </div>
        </div>
    </div>
</div>