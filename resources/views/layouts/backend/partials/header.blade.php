<header class="kt-header fixed top-0 z-10 start-0 end-0 flex items-stretch shrink-0 bg-background" data-kt-sticky="true"
    data-kt-sticky-class="border-b border-border" data-kt-sticky-name="header" id="header">
    <!-- Container -->
    <div class="kt-container-fixed flex justify-between items-stretch lg:gap-4" id="headerContainer">
        <!-- Mobile Logo -->
        <div class="flex gap-2.5 lg:hidden items-center -ms-1">
            <a class="shrink-0" href="javascript:void(0)">
                <img class="max-h-[25px] w-full" src="{{ asset('assets/media/app/mini-logo.svg') }}" />
            </a>
            <div class="flex items-center">
                <button class="kt-btn kt-btn-icon kt-btn-ghost" data-kt-drawer-toggle="#sidebar">
                    <i class="ki-filled ki-menu">
                    </i>
                </button>
                <button class="kt-btn kt-btn-icon kt-btn-ghost" data-kt-drawer-toggle="#mega_menu_wrapper">
                    <i class="ki-filled ki-burger-menu-2">
                    </i>
                </button>
            </div>
        </div>
        <!-- End of Mobile Logo -->
        <!--Megamenu Contaoner-->
        <div class="flex items-stretch" id="megaMenuContainer">
        </div>
        <!--End of Megamenu Contaoner-->
        <!-- Topbar -->
        <div class="flex items-center gap-2.5">
            <!-- User -->
            <div class="shrink-0" data-kt-dropdown="true" data-kt-dropdown-offset="10px, 10px"
                data-kt-dropdown-offset-rtl="-20px, 10px" data-kt-dropdown-placement="bottom-end"
                data-kt-dropdown-placement-rtl="bottom-start" data-kt-dropdown-trigger="click">
                <div class="cursor-pointer shrink-0" data-kt-dropdown-toggle="true">
                    @php
                    $user = auth()->user(); 
                    $avatarUrl = $user->getConfig('avatar') ? asset('storage/'.$user->getConfig('avatar')) : asset('assets/media/avatars/blank.png'); 
                    @endphp
                    <img alt="" class="size-9 rounded-full border-2 border-green-500 shrink-0"
                        src="{{ $avatarUrl }}" />
                </div>
                <div class="kt-dropdown-menu w-[250px]" data-kt-dropdown-menu="true">
                    <div class="flex items-center justify-between px-2.5 py-1.5 gap-1.5">
                        <div class="flex items-center gap-2">
                            <img alt="" class="size-9 shrink-0 rounded-full border-2 border-green-500"
                                src="{{ $avatarUrl }}" />
                            <div class="flex flex-col gap-1.5">
                                <span class="text-sm text-foreground font-semibold leading-none">
                                    {{ old('nombres', $user->nombres) }}
                                </span>
                                <a class="text-xs text-secondary-foreground hover:text-primary font-medium leading-none"
                                    href="javascript:void(0)">
                                    {{ old('correo', $user->correo) }}
                                </a>
                            </div>
                        </div>
                        <span class="kt-badge kt-badge-sm kt-badge-primary kt-badge-outline">
                                {{ auth()->user()->roles->first()?->name ?? 'Sin Rol' }}
                        </span>
                    </div>
                    <ul class="kt-dropdown-menu-sub">
                        <li>
                            <div class="kt-dropdown-menu-separator">
                            </div>
                        </li>

                        @can('edicion.perfil')
                        <li>
                            <a class="kt-dropdown-menu-link" href="{{ route('profile.edit') }}">
                                <i class="ki-filled ki-badge">
                                </i>
                                Mi Perfil
                            </a>
                        </li>
                        @endcan

                        @can('users.view')
                        <li>
                            <a class="kt-dropdown-menu-link" href="{{ route('admin.users.index') }}">
                                <i class="ki-filled ki-profile-circle">
                                </i>
                                Control de Usuarios
                            </a>
                        </li>
                        @endcan

                        @can('roles.view')
                        <li>
                            <a class="kt-dropdown-menu-link" href="{{ route('admin.roles.index') }}">
                                <i class="ki-filled ki-message-programming">
                                </i>
                                Roles y Permisos
                            </a>
                        </li>
                        @endcan
                        
                        <li>
                            <a class="kt-dropdown-menu-link" href="{{route('public.index')}}">
                                <i class="ki-filled ki-message-programming">
                                </i>
                                Sitio Público
                            </a>
                        </li>
                        <li>
                            <div class="kt-dropdown-menu-separator">
                            </div>
                        </li>
                    </ul>
                    <div class="px-2.5 pt-1.5 mb-2.5 flex flex-col gap-3.5">
                        <div class="flex items-center gap-2 justify-between">
                            <span class="flex items-center gap-2">
                                <i class="ki-filled ki-moon text-base text-muted-foreground">
                                </i>
                                <span class="font-medium text-2sm">
                                    Modo Obscuro
                                </span>
                            </span>
                            <input class="kt-switch" data-kt-theme-switch-state="dark"
                                data-kt-theme-switch-toggle="true" name="check" type="checkbox" value="1" />
                        </div>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf <!-- Token de seguridad indispensable -->
                            <button type="submit" class="kt-btn kt-btn-outline justify-center w-full">
                            Salir
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <!-- End of User -->
        </div>
        <!-- End of Topbar -->
    </div>
    <!-- End of Container -->
</header>