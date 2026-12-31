<div class="kt-modal" data-kt-modal="true" id="search_modal">
    <div class="kt-modal-content max-w-[600px] top-[15%]">
        <div class="kt-modal-header py-4 px-5">
            <i class="ki-filled ki-magnifier text-muted-foreground text-xl">
            </i>
            <input class="kt-input kt-input-ghost" name="query" placeholder="Tap to start search" type="text"
                value="" />
            <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-dim shrink-0" data-kt-modal-dismiss="true">
                <i class="ki-filled ki-cross">
                </i>
            </button>
        </div>
        <div class="kt-modal-body p-0 pb-5">
            <div class="kt-tabs kt-tabs-line justify-between px-5 mb-2.5" data-kt-tabs="true">
                <div class="flex items-center gap-5">
                    <button class="kt-tab-toggle py-5 active" data-kt-tab-toggle="#search_modal_mixed">
                        Mixed
                    </button>
                    <button class="kt-tab-toggle py-5" data-kt-tab-toggle="#search_modal_settings">
                        Settings
                    </button>
                    <button class="kt-tab-toggle py-5" data-kt-tab-toggle="#search_modal_integrations">
                        Integrations
                    </button>
                    <button class="kt-tab-toggle py-5" data-kt-tab-toggle="#search_modal_users">
                        Users
                    </button>
                    <button class="kt-tab-toggle py-5" data-kt-tab-toggle="#search_modal_docs">
                        Docs
                    </button>
                    <button class="kt-tab-toggle py-5" data-kt-tab-toggle="#search_modal_empty">
                        Empty
                    </button>
                    <button class="kt-tab-toggle py-5" data-kt-tab-toggle="#search_modal_no-results">
                        No Results
                    </button>
                </div>
                <div class="kt-menu -mt-px" data-kt-menu="true">
                    <div class="kt-menu-item" data-kt-menu-item-offset="0, 10px"
                        data-kt-menu-item-placement="bottom-end" data-kt-menu-item-placement-rtl="bottom-start"
                        data-kt-menu-item-toggle="dropdown" data-kt-menu-item-trigger="click">
                        <button class="kt-menu-toggle kt-btn kt-btn-icon kt-btn-ghost">
                            <i class="ki-filled ki-setting-2">
                            </i>
                        </button>
                        <div class="kt-menu-dropdown kt-menu-default w-full max-w-[175px]" data-kt-menu-dismiss="true">
                            <div class="kt-menu-item">
                                <a class="kt-menu-link" href="#">
                                    <span class="kt-menu-icon">
                                        <i class="ki-filled ki-document">
                                        </i>
                                    </span>
                                    <span class="kt-menu-title">
                                        View
                                    </span>
                                </a>
                            </div>
                            <div class="kt-menu-item" data-kt-menu-item-offset="-15px, 0"
                                data-kt-menu-item-placement="right-start" data-kt-menu-item-toggle="dropdown"
                                data-kt-menu-item-trigger="click|lg:hover">
                                <div class="kt-menu-link">
                                    <span class="kt-menu-icon">
                                        <i class="ki-filled ki-notification-status">
                                        </i>
                                    </span>
                                    <span class="kt-menu-title">
                                        Export
                                    </span>
                                    <span class="kt-menu-arrow">
                                        <i class="ki-filled ki-right text-xs rtl:transform rtl:rotate-180">
                                        </i>
                                    </span>
                                </div>
                                <div class="kt-menu-dropdown kt-menu-default w-full max-w-[175px]">
                                    <div class="kt-menu-item">
                                        <a class="kt-menu-link" href="html/demo1/account/home/settings-sidebar.html">
                                            <span class="kt-menu-icon">
                                                <i class="ki-filled ki-sms">
                                                </i>
                                            </span>
                                            <span class="kt-menu-title">
                                                Email
                                            </span>
                                        </a>
                                    </div>
                                    <div class="kt-menu-item">
                                        <a class="kt-menu-link" href="html/demo1/account/home/settings-sidebar.html">
                                            <span class="kt-menu-icon">
                                                <i class="ki-filled ki-message-notify">
                                                </i>
                                            </span>
                                            <span class="kt-menu-title">
                                                SMS
                                            </span>
                                        </a>
                                    </div>
                                    <div class="kt-menu-item">
                                        <a class="kt-menu-link" href="html/demo1/account/home/settings-sidebar.html">
                                            <span class="kt-menu-icon">
                                                <i class="ki-filled ki-notification-status">
                                                </i>
                                            </span>
                                            <span class="kt-menu-title">
                                                Push
                                            </span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <a class="kt-menu-link" href="#">
                                    <span class="kt-menu-icon">
                                        <i class="ki-filled ki-pencil">
                                        </i>
                                    </span>
                                    <span class="kt-menu-title">
                                        Edit
                                    </span>
                                </a>
                            </div>
                            <div class="kt-menu-item">
                                <a class="kt-menu-link" href="#">
                                    <span class="kt-menu-icon">
                                        <i class="ki-filled ki-trash">
                                        </i>
                                    </span>
                                    <span class="kt-menu-title">
                                        Delete
                                    </span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="kt-scrollable-y-auto" data-kt-scrollable="true" data-kt-scrollable-max-height="auto"
                data-kt-scrollable-offset="300px">
                <div class="" id="search_modal_mixed">
                    <div class="flex flex-col gap-2.5">
                        <div>
                            <div class="text-xs text-secondary-foreground font-medium pt-2.5 pb-1.5 ps-5">
                                Settings
                            </div>
                            <div class="kt-menu kt-menu-default px-0.5 flex-col">
                                <div class="kt-menu-item">
                                    <a class="kt-menu-link" href="#">
                                        <span class="kt-menu-icon">
                                            <i class="ki-filled ki-badge">
                                            </i>
                                        </span>
                                        <span class="kt-menu-title">
                                            Public Profile
                                        </span>
                                    </a>
                                </div>
                                <div class="kt-menu-item">
                                    <a class="kt-menu-link" href="#">
                                        <span class="kt-menu-icon">
                                            <i class="ki-filled ki-setting-2">
                                            </i>
                                        </span>
                                        <span class="kt-menu-title">
                                            My Account
                                        </span>
                                    </a>
                                </div>
                                <div class="kt-menu-item">
                                    <a class="kt-menu-link" href="#">
                                        <span class="kt-menu-icon">
                                            <i class="ki-filled ki-message-programming">
                                            </i>
                                        </span>
                                        <span class="kt-menu-title">
                                            Devs Forum
                                        </span>
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="border-b border-b-border">
                        </div>
                        <div>
                            <div class="text-xs text-secondary-foreground font-medium pt-2.5 pb-1.5 ps-5">
                                Integrations
                            </div>
                            <div class="kt-menu kt-menu-default px-0.5 flex-col">
                                <div class="kt-menu-item">
                                    <div class="kt-menu-link flex items-center jistify-between gap-2">
                                        <div class="flex items-center grow gap-2">
                                            <div
                                                class="flex items-center justify-center size-10 shrink-0 rounded-full border border-border bg-accent/60">
                                                <img alt="" class="size-6 shrink-0"
                                                    src="{{ asset('assets/media/brand-logos/jira.svg') }}" />
                                            </div>
                                            <div class="flex flex-col gap-0.5">
                                                <a class="text-sm font-semibold text-mono hover:text-primary" href="#">
                                                    Jira
                                                </a>
                                                <span class="text-xs font-medium text-secondary-foreground">
                                                    Project management
                                                </span>
                                            </div>
                                        </div>
                                        <div class="flex justify-end shrink-0">
                                            <div class="flex -space-x-2">
                                                <div class="flex">
                                                    <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                        src="{{ asset('assets/media/avatars/300-4.png') }}" />
                                                </div>
                                                <div class="flex">
                                                    <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                        src="{{ asset('assets/media/avatars/300-1.png') }}" />
                                                </div>
                                                <div class="flex">
                                                    <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                        src="{{ asset('assets/media/avatars/300-2.png') }}" />
                                                </div>
                                                <div class="flex">
                                                    <span
                                                        class="hover:z-5 relative inline-flex items-center justify-center shrink-0 rounded-full ring-1 font-semibold leading-none text-2xs size-6 text-white size-6 ring-background bg-green-500">
                                                        +3
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="kt-menu-item">
                                    <div class="kt-menu-link flex items-center jistify-between gap-2">
                                        <div class="flex items-center grow gap-2">
                                            <div
                                                class="flex items-center justify-center size-10 shrink-0 rounded-full border border-border bg-accent/60">
                                                <img alt="" class="size-6 shrink-0"
                                                    src="{{ asset('assets/media/brand-logos/inferno.svg') }}" />
                                            </div>
                                            <div class="flex flex-col gap-0.5">
                                                <a class="text-sm font-semibold text-mono hover:text-primary" href="#">
                                                    Inferno
                                                </a>
                                                <span class="text-xs font-medium text-secondary-foreground">
                                                    Real-time photo sharing app
                                                </span>
                                            </div>
                                        </div>
                                        <div class="flex justify-end shrink-0">
                                            <div class="flex -space-x-2">
                                                <div class="flex">
                                                    <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                        src="{{ asset('assets/media/avatars/300-14.png') }}" />
                                                </div>
                                                <div class="flex">
                                                    <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                        src="{{ asset('assets/media/avatars/300-12.png') }}" />
                                                </div>
                                                <div class="flex">
                                                    <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                        src="{{ asset('assets/media/avatars/300-9.png') }}" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="border-b border-b-border">
                        </div>
                        <div>
                            <div class="text-xs text-secondary-foreground font-medium pt-2.5 pb-1.5 ps-5">
                                Users
                            </div>
                            <div class="kt-menu kt-menu-default px-0.5 flex-col">
                                <div class="grid gap-1">
                                    <div class="kt-menu-item">
                                        <div class="kt-menu-link flex justify-between gap-2">
                                            <div class="flex items-center gap-2.5">
                                                <img alt="" class="rounded-full size-9 shrink-0"
                                                    src="{{ asset('assets/media/avatars/300-3.png') }}" />
                                                <div class="flex flex-col">
                                                    <a class="text-sm font-semibold text-mono hover:text-primary mb-px"
                                                        href="#">
                                                        Tyler Hero
                                                    </a>
                                                    <span class="text-2sm font-normal text-muted-foreground">
                                                        tyler.hero@gmail.com connections
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2.5">
                                                <div
                                                    class="kt-badge rounded-full kt-badge-outline kt-badge-success gap-1.5">
                                                    <span class="kt-badge-dot">
                                                    </span>
                                                    In Office
                                                </div>
                                                <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                                    <i class="ki-filled ki-dots-vertical text-lg">
                                                    </i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="kt-menu-item">
                                        <div class="kt-menu-link flex justify-between gap-2">
                                            <div class="flex items-center gap-2.5">
                                                <img alt="" class="rounded-full size-9 shrink-0"
                                                    src="{{ asset('assets/media/avatars/300-1.png') }}" />
                                                <div class="flex flex-col">
                                                    <a class="text-sm font-semibold text-mono hover:text-primary mb-px"
                                                        href="#">
                                                        Esther Howard
                                                    </a>
                                                    <span class="text-2sm font-normal text-muted-foreground">
                                                        esther.howard@gmail.com connections
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2.5">
                                                <div
                                                    class="kt-badge rounded-full kt-badge-outline kt-badge-destructive gap-1.5">
                                                    <span class="kt-badge-dot">
                                                    </span>
                                                    On Leave
                                                </div>
                                                <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                                    <i class="ki-filled ki-dots-vertical text-lg">
                                                    </i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="hidden" id="search_modal_settings">
                    <div class="kt-menu kt-menu-default px-0.5 flex-col">
                        <div class="text-xs text-secondary-foreground font-medium pt-2.5 ps-5 pb-1.5">
                            Shortcuts
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-home-2">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    Go to Dashboard
                                </span>
                            </a>
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-badge">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    Public Profile
                                </span>
                            </a>
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-profile-circle">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    My Profile
                                </span>
                            </a>
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-setting-2">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    My Account
                                </span>
                            </a>
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-message-programming">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    Devs Forum
                                </span>
                            </a>
                        </div>
                        <div class="text-xs text-secondary-foreground font-medium pt-2.5 ps-5 pt-2.5 pb-1.5">
                            Actions
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-user">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    Create User
                                </span>
                            </a>
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-user-edit">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    Create Team
                                </span>
                            </a>
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-subtitle">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    Change Plan
                                </span>
                            </a>
                        </div>
                        <div class="kt-menu-item">
                            <a class="kt-menu-link" href="#">
                                <span class="kt-menu-icon">
                                    <i class="ki-filled ki-setting">
                                    </i>
                                </span>
                                <span class="kt-menu-title">
                                    Setup Branding
                                </span>
                            </a>
                        </div>
                    </div>
                </div>
                <div class="hidden" id="search_modal_integrations">
                    <div class="kt-menu kt-menu-default px-0.5 flex-col">
                        <div class="kt-menu-item">
                            <div class="kt-menu-link flex items-center jistify-between gap-2">
                                <div class="flex items-center grow gap-2">
                                    <div
                                        class="flex items-center justify-center size-10 shrink-0 rounded-full border border-border bg-accent/60">
                                        <img alt="" class="size-6 shrink-0" src="{{ asset('assets/media/brand-logos/jira.svg') }}" />
                                    </div>
                                    <div class="flex flex-col gap-0.5">
                                        <a class="text-sm font-semibold text-mono hover:text-primary" href="#">
                                            Jira
                                        </a>
                                        <span class="text-xs font-medium text-secondary-foreground">
                                            Project management
                                        </span>
                                    </div>
                                </div>
                                <div class="flex justify-end shrink-0">
                                    <div class="flex -space-x-2">
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-4.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-1.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-2.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <span
                                                class="hover:z-5 relative inline-flex items-center justify-center shrink-0 rounded-full ring-1 font-semibold leading-none text-2xs size-6 text-white size-6 ring-background bg-green-500">
                                                +3
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="kt-menu-item">
                            <div class="kt-menu-link flex items-center jistify-between gap-2">
                                <div class="flex items-center grow gap-2">
                                    <div
                                        class="flex items-center justify-center size-10 shrink-0 rounded-full border border-border bg-accent/60">
                                        <img alt="" class="size-6 shrink-0"
                                            src="{{ asset('assets/media/brand-logos/inferno.svg') }}" />
                                    </div>
                                    <div class="flex flex-col gap-0.5">
                                        <a class="text-sm font-semibold text-mono hover:text-primary" href="#">
                                            Inferno
                                        </a>
                                        <span class="text-xs font-medium text-secondary-foreground">
                                            Real-time photo sharing app
                                        </span>
                                    </div>
                                </div>
                                <div class="flex justify-end shrink-0">
                                    <div class="flex -space-x-2">
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-14.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-12.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-9.png') }}" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="kt-menu-item">
                            <div class="kt-menu-link flex items-center jistify-between gap-2">
                                <div class="flex items-center grow gap-2">
                                    <div
                                        class="flex items-center justify-center size-10 shrink-0 rounded-full border border-border bg-accent/60">
                                        <img alt="" class="size-6 shrink-0"
                                            src="{{ asset('assets/media/brand-logos/evernote.svg') }}" />
                                    </div>
                                    <div class="flex flex-col gap-0.5">
                                        <a class="text-sm font-semibold text-mono hover:text-primary" href="#">
                                            Evernote
                                        </a>
                                        <span class="text-xs font-medium text-secondary-foreground">
                                            Notes management app
                                        </span>
                                    </div>
                                </div>
                                <div class="flex justify-end shrink-0">
                                    <div class="flex -space-x-2">
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-6.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-3.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-1.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-8.png') }}" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="kt-menu-item">
                            <div class="kt-menu-link flex items-center jistify-between gap-2">
                                <div class="flex items-center grow gap-2">
                                    <div
                                        class="flex items-center justify-center size-10 shrink-0 rounded-full border border-border bg-accent/60">
                                        <img alt="" class="size-6 shrink-0" src="{{ asset('assets/media/brand-logos/gitlab.svg') }}" />
                                    </div>
                                    <div class="flex flex-col gap-0.5">
                                        <a class="text-sm font-semibold text-mono hover:text-primary" href="#">
                                            Gitlab
                                        </a>
                                        <span class="text-xs font-medium text-secondary-foreground">
                                            Notes management app
                                        </span>
                                    </div>
                                </div>
                                <div class="flex justify-end shrink-0">
                                    <div class="flex -space-x-2">
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-18.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-17.png') }}" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="kt-menu-item">
                            <div class="kt-menu-link flex items-center jistify-between gap-2">
                                <div class="flex items-center grow gap-2">
                                    <div
                                        class="flex items-center justify-center size-10 shrink-0 rounded-full border border-border bg-accent/60">
                                        <img alt="" class="size-6 shrink-0"
                                            src="{{ asset('assets/media/brand-logos/google-webdev.svg') }}" />
                                    </div>
                                    <div class="flex flex-col gap-0.5">
                                        <a class="text-sm font-semibold text-mono hover:text-primary" href="#">
                                            Google webdev
                                        </a>
                                        <span class="text-xs font-medium text-secondary-foreground">
                                            Building web expierences
                                        </span>
                                    </div>
                                </div>
                                <div class="flex justify-end shrink-0">
                                    <div class="flex -space-x-2">
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-14.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-20.png') }}" />
                                        </div>
                                        <div class="flex">
                                            <img class="hover:z-5 relative shrink-0 rounded-full ring-1 ring-background size-6"
                                                src="{{ asset('assets/media/avatars/300-21.png') }}" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="kt-menu-item px-4 pt-2">
                            <a class="kt-btn kt-btn-outline justify-center" href="#">
                                Go to Apps
                            </a>
                        </div>
                    </div>
                </div>
                <div class="hidden" id="search_modal_users">
                    <div class="kt-menu kt-menu-default px-0.5 flex-col">
                        <div class="grid gap-1">
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <img alt="" class="rounded-full size-9 shrink-0"
                                            src="{{ asset('assets/media/avatars/300-3.png') }}" />
                                        <div class="flex flex-col">
                                            <a class="text-sm font-semibold text-mono hover:text-primary mb-px"
                                                href="#">
                                                Tyler Hero
                                            </a>
                                            <span class="text-2sm font-normal text-muted-foreground">
                                                tyler.hero@gmail.com connections
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2.5">
                                        <div class="kt-badge rounded-full kt-badge-outline kt-badge-success gap-1.5">
                                            <span class="kt-badge-dot">
                                            </span>
                                            In Office
                                        </div>
                                        <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                            <i class="ki-filled ki-dots-vertical text-lg">
                                            </i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <img alt="" class="rounded-full size-9 shrink-0"
                                            src="{{ asset('assets/media/avatars/300-1.png') }}" />
                                        <div class="flex flex-col">
                                            <a class="text-sm font-semibold text-mono hover:text-primary mb-px"
                                                href="#">
                                                Esther Howard
                                            </a>
                                            <span class="text-2sm font-normal text-muted-foreground">
                                                esther.howard@gmail.com connections
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2.5">
                                        <div
                                            class="kt-badge rounded-full kt-badge-outline kt-badge-destructive gap-1.5">
                                            <span class="kt-badge-dot">
                                            </span>
                                            On Leave
                                        </div>
                                        <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                            <i class="ki-filled ki-dots-vertical text-lg">
                                            </i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <img alt="" class="rounded-full size-9 shrink-0"
                                            src="{{ asset('assets/media/avatars/300-11.png') }}" />
                                        <div class="flex flex-col">
                                            <a class="text-sm font-semibold text-mono hover:text-primary mb-px"
                                                href="#">
                                                Jacob Jones
                                            </a>
                                            <span class="text-2sm font-normal text-muted-foreground">
                                                jacob.jones@gmail.com connections
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2.5">
                                        <div class="kt-badge rounded-full kt-badge-outline kt-badge-primary gap-1.5">
                                            <span class="kt-badge-dot">
                                            </span>
                                            Remote
                                        </div>
                                        <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                            <i class="ki-filled ki-dots-vertical text-lg">
                                            </i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <img alt="" class="rounded-full size-9 shrink-0"
                                            src="{{ asset('assets/media/avatars/300-5.png') }}" />
                                        <div class="flex flex-col">
                                            <a class="text-sm font-semibold text-mono hover:text-primary mb-px"
                                                href="#">
                                                TLeslie Alexander
                                            </a>
                                            <span class="text-2sm font-normal text-muted-foreground">
                                                leslie.alexander@gmail.com connections
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2.5">
                                        <div class="kt-badge rounded-full kt-badge-outline kt-badge-success gap-1.5">
                                            <span class="kt-badge-dot">
                                            </span>
                                            In Office
                                        </div>
                                        <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                            <i class="ki-filled ki-dots-vertical text-lg">
                                            </i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <img alt="" class="rounded-full size-9 shrink-0"
                                            src="{{ asset('assets/media/avatars/300-2.png') }}" />
                                        <div class="flex flex-col">
                                            <a class="text-sm font-semibold text-mono hover:text-primary mb-px"
                                                href="#">
                                                Cody Fisher
                                            </a>
                                            <span class="text-2sm font-normal text-muted-foreground">
                                                cody.fisher@gmail.com connections
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2.5">
                                        <div class="kt-badge rounded-full kt-badge-outline kt-badge-primary gap-1.5">
                                            <span class="kt-badge-dot">
                                            </span>
                                            Remote
                                        </div>
                                        <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                            <i class="ki-filled ki-dots-vertical text-lg">
                                            </i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="kt-menu-item px-4 pt-2">
                                <a class="kt-btn kt-btn-outline justify-center" href="#">
                                    Go to Users
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="hidden" id="search_modal_docs">
                    <div class="kt-menu kt-menu-default px-0.5 flex-col">
                        <div class="grid">
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex items-center">
                                    <div class="flex items-center grow gap-2.5">
                                        <img src="{{ asset('assets/media/file-types/pdf.svg') }}" />
                                        <div class="flex flex-col">
                                            <span
                                                class="text-sm font-semibold text-mono cursor-pointer hover:text-primary mb-px">
                                                Project-pitch.pdf
                                            </span>
                                            <span class="text-xs font-medium text-muted-foreground">
                                                4.7 MB 26 Sep 2024 3:20 PM
                                            </span>
                                        </div>
                                    </div>
                                    <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                        <i class="ki-filled ki-dots-vertical text-lg">
                                        </i>
                                    </button>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex items-center">
                                    <div class="flex items-center grow gap-2.5">
                                        <img src="{{ asset('assets/media/file-types/doc.svg') }}" />
                                        <div class="flex flex-col">
                                            <span
                                                class="text-sm font-semibold text-mono cursor-pointer hover:text-primary mb-px">
                                                Report-v1.docx
                                            </span>
                                            <span class="text-xs font-medium text-muted-foreground">
                                                2.3 MB 1 Oct 2024 12:00 PM
                                            </span>
                                        </div>
                                    </div>
                                    <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                        <i class="ki-filled ki-dots-vertical text-lg">
                                        </i>
                                    </button>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex items-center">
                                    <div class="flex items-center grow gap-2.5">
                                        <img src="{{ asset('assets/media/file-types/javascript.svg') }}" />
                                        <div class="flex flex-col">
                                            <span
                                                class="text-sm font-semibold text-mono cursor-pointer hover:text-primary mb-px">
                                                Framework-App.js
                                            </span>
                                            <span class="text-xs font-medium text-muted-foreground">
                                                0.8 MB 17 Oct 2024 6:46 PM
                                            </span>
                                        </div>
                                    </div>
                                    <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                        <i class="ki-filled ki-dots-vertical text-lg">
                                        </i>
                                    </button>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex items-center">
                                    <div class="flex items-center grow gap-2.5">
                                        <img src="{{ asset('assets/media/file-types/ai.svg') }}" />
                                        <div class="flex flex-col">
                                            <span
                                                class="text-sm font-semibold text-mono cursor-pointer hover:text-primary mb-px">
                                                Framework-App.js
                                            </span>
                                            <span class="text-xs font-medium text-muted-foreground">
                                                0.8 MB 17 Oct 2024 6:46 PM
                                            </span>
                                        </div>
                                    </div>
                                    <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                        <i class="ki-filled ki-dots-vertical text-lg">
                                        </i>
                                    </button>
                                </div>
                            </div>
                            <div class="kt-menu-item">
                                <div class="kt-menu-link flex items-center">
                                    <div class="flex items-center grow gap-2.5">
                                        <img src="{{ asset('assets/media/file-types/php.svg') }}" />
                                        <div class="flex flex-col">
                                            <span
                                                class="text-sm font-semibold text-mono cursor-pointer hover:text-primary mb-px">
                                                appController.js
                                            </span>
                                            <span class="text-xs font-medium text-muted-foreground">
                                                0.1 MB 21 Nov 2024 3:20 PM
                                            </span>
                                        </div>
                                    </div>
                                    <button class="kt-btn kt-btn-icon kt-btn-ghost kt-btn-sm">
                                        <i class="ki-filled ki-dots-vertical text-lg">
                                        </i>
                                    </button>
                                </div>
                            </div>
                            <div class="kt-menu-item px-4 pt-2.5">
                                <a class="kt-btn kt-btn-outline justify-center" href="#">
                                    Go to Users
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="hidden" id="search_modal_empty">
                    <div class="flex flex-col text-center py-9 gap-5">
                        <div class="flex justify-center">
                            <img alt="image" class="dark:hidden max-h-[113px]"
                                src="{{ asset('assets/media/illustrations/33.svg') }}" />
                            <img alt="image" class="light:hidden max-h-[113px]"
                                src="{{ asset('assets/media/illustrations/33-dark.svg') }}" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <h3 class="text-base font-semibold text-mono text-center">
                                Looking for something..
                            </h3>
                            <span class="text-sm font-medium text-center text-secondary-foreground">
                                Initiate your digital experience with
                                <br />
                                our intuitive dashboard
                            </span>
                        </div>
                        <div class="flex justify-center">
                            <a class="kt-btn kt-btn-outline flex justify-center" href="#">
                                View Projects
                            </a>
                        </div>
                    </div>
                </div>
                <div class="hidden" id="search_modal_no-results">
                    <div class="flex flex-col text-center py-9 gap-5">
                        <div class="flex justify-center">
                            <img alt="image" class="dark:hidden max-h-[113px]"
                                src="{{ asset('assets/media/illustrations/33.svg') }}" />
                            <img alt="image" class="light:hidden max-h-[113px]"
                                src="{{ asset('assets/media/illustrations/33-dark.svg') }}" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <h3 class="text-base font-semibold text-mono text-center">
                                No Results Found
                            </h3>
                            <span class="text-sm font-medium text-center text-secondary-foreground">
                                Refine your query to discover relevant items
                            </span>
                        </div>
                        <div class="flex justify-center">
                            <a class="kt-btn kt-btn-outline flex justify-center" href="#">
                                View Projects
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Share Profile Modal -->
<div class="kt-modal" data-kt-modal="true" id="share_profile_modal">
    <div class="kt-modal-content max-w-[500px] top-5 lg:top-[15%]">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">
                Share Profile
            </h3>
            <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost shrink-0" data-kt-modal-dismiss="true">
                <i class="ki-filled ki-cross">
                </i>
            </button>
        </div>
        <div class="kt-modal-body grid gap-5 px-0 py-5">
            <div class="flex flex-col px-5 gap-2.5">
                <div class="flex flex-center gap-1">
                    <label class="text-mono font-semibold text-sm">
                        Share read-only link
                    </label>
                    <i class="ki-filled ki-information-2 text-muted-foreground text-sm">
                    </i>
                </div>
                <label class="kt-input">
                    <input type="text" value="" />
                    <button class="kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost -me-2">
                        <i class="ki-filled ki-copy">
                        </i>
                    </button>
                </label>
            </div>
            <div class="border-b border-b-border">
            </div>
            <div class="flex flex-col px-5 gap-2.5">
                <div class="flex flex-center gap-1">
                    <label class="text-mono font-semibold text-sm">
                        Share via email
                    </label>
                    <i class="ki-filled ki-information-2 text-muted-foreground text-sm">
                    </i>
                </div>
                <div class="flex flex-center gap-2.5">
                    <label class="kt-input">
                        <input type="text" value="miles.turner@gmail.com" />
                    </label>
                    <button class="kt-btn kt-btn-primary">
                        Share
                    </button>
                </div>
            </div>
            <div class="kt-scrollable-y-auto max-h-[300px]">
                <div class="flex flex-col px-5 gap-3">
                    <div class="flex items-center flex-wrap gap-2">
                        <div class="flex items-center grow gap-2.5">
                            <img alt="" class="rounded-full size-9 shrink-0" src="{{ asset('assets/media/avatars/300-3.png') }}" />
                            <div class="flex flex-col">
                                <a class="text-sm font-semibold text-mono hover:text-primary mb-px" href="#">
                                    Tyler Hero
                                </a>
                                <a class="hover:text-primary text-2sm text-secondary-foreground" href="#">
                                    tyler.hero@gmail.com
                                </a>
                            </div>
                        </div>
                        <select class="kt-select max-w-24" data-kt-select="true">
                            <option selected="">
                                Owner
                            </option>
                            <option>
                                Editor
                            </option>
                            <option>
                                Viewer
                            </option>
                        </select>
                    </div>
                    <div class="flex items-center flex-wrap gap-2">
                        <div class="flex items-center grow gap-2.5">
                            <img alt="" class="rounded-full size-9 shrink-0" src="{{ asset('assets/media/avatars/300-1.png') }}" />
                            <div class="flex flex-col">
                                <a class="text-sm font-semibold text-mono hover:text-primary mb-px" href="#">
                                    Esther Howard
                                </a>
                                <a class="hover:text-primary text-2sm text-secondary-foreground" href="#">
                                    esther.howard@gmail.com
                                </a>
                            </div>
                        </div>
                        <select class="kt-select max-w-24" data-kt-select="true">
                            <option>
                                Owner
                            </option>
                            <option selected="">
                                Editor
                            </option>
                            <option>
                                Viewer
                            </option>
                        </select>
                    </div>
                    <div class="flex items-center flex-wrap gap-2">
                        <div class="flex items-center grow gap-2.5">
                            <img alt="" class="rounded-full size-9 shrink-0" src="{{ asset('assets/media/avatars/300-11.png') }}" />
                            <div class="flex flex-col">
                                <a class="text-sm font-semibold text-mono hover:text-primary mb-px" href="#">
                                    Jacob Jones
                                </a>
                                <a class="hover:text-primary text-2sm text-secondary-foreground" href="#">
                                    jacob.jones@gmail.com
                                </a>
                            </div>
                        </div>
                        <select class="kt-select max-w-24" data-kt-select="true">
                            <option>
                                Owner
                            </option>
                            <option>
                                Editor
                            </option>
                            <option selected="">
                                Viewer
                            </option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="border-b border-b-border">
            </div>
            <div class="flex flex-col px-5 gap-4">
                <label class="text-mono font-semibold text-sm">
                    Settings
                </label>
                <div class="flex flex-center justify-between flex-wrap gap-2">
                    <div class="flex flex-center gap-1.5">
                        <i class="ki-filled ki-user text-muted-foreground">
                        </i>
                        <div class="flex flex-center text-secondary-foreground font-medium text-xs">
                            Anyone at
                            <a class="text-xs font-medium link mx-1" href="#">
                                {{ $config['system_app_name'] ?? config('app.name') }}
                            </a>
                            can view
                        </div>
                    </div>
                    <button class="kt-link kt-link-sm kt-link-underlined kt-link-dashed">
                        Change Access
                    </button>
                </div>
                <div class="flex flex-center justify-between flex-wrap gap-2 mb-2.5">
                    <div class="flex flex-center gap-1.5">
                        <i class="ki-filled ki-icon text-muted-foreground">
                        </i>
                        <div class="flex flex-center text-secondary-foreground font-medium text-xs">
                            Anyone with link can edit
                        </div>
                    </div>
                    <button class="kt-link kt-link-sm kt-link-underlined kt-link-dashed">
                        Set Password
                    </button>
                </div>
                <button class="kt-btn kt-btn-primary justify-center">
                    Done
                </button>
            </div>
        </div>
    </div>
</div>
<!-- End of Share Profile Modal -->
<div class="kt-modal" data-kt-modal="true" id="give_award_modal">
    <div class="kt-modal-content max-w-[500px] top-[15%]">
        <div class="kt-modal-header pr-2.5">
            <h3 class="kt-modal-title">
                Give Award
            </h3>
            <button class="kt-btn kt-btn-icon kt-btn-ghost shrink-0" data-kt-modal-dismiss="true">
                <i class="ki-filled ki-black-left">
                </i>
            </button>
        </div>
        <div class="kt-modal-body grid gap-5 px-0 py-5">
            <div class="flex flex-col px-5 gap-2.5">
                <div class="flex flex-center gap-1">
                    <label class="text-mono font-semibold text-sm">
                        Share read-only link
                    </label>
                    <i class="ki-filled ki-information-2 text-muted-foreground text-sm">
                    </i>
                </div>
                <label class="kt-input">
                    <input type="text" value="" />
                    <button class="kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost -me-2">
                        <i class="ki-filled ki-copy">
                        </i>
                    </button>
                </label>
            </div>
            <div class="border-b border-b-border">
            </div>
            <div class="flex flex-col px-5 gap-2.5">
                <div class="flex flex-center gap-1">
                    <label class="text-mono font-semibold text-sm">
                        Share via email
                    </label>
                    <i class="ki-filled ki-information-2 text-muted-foreground text-sm">
                    </i>
                </div>
                <div class="flex flex-center gap-2.5">
                    <label class="kt-input">
                        <input type="text" value="miles.turner@gmail.com" />
                    </label>
                    <button class="kt-btn kt-btn-primary">
                        Share
                    </button>
                </div>
            </div>
            <div class="kt-scrollable-y-auto max-h-[300px]">
                <div class="flex flex-col px-5 gap-3">
                    <div class="flex items-center flex-wrap gap-2">
                        <div class="flex items-center grow gap-2.5">
                            <img alt="" class="rounded-full size-9 shrink-0" src="{{ asset('assets/media/avatars/300-3.png') }}" />
                            <div class="flex flex-col">
                                <a class="text-sm font-semibold text-mono hover:text-primary mb-px" href="#">
                                    Tyler Hero
                                </a>
                                <a class="hover:text-primary text-2sm text-secondary-foreground" href="#">
                                    tyler.hero@gmail.com
                                </a>
                            </div>
                        </div>
                        <select class="kt-select max-w-24" data-kt-select="true">
                            <option selected="">
                                Owner
                            </option>
                            <option>
                                Editor
                            </option>
                            <option>
                                Viewer
                            </option>
                        </select>
                    </div>
                    <div class="flex items-center flex-wrap gap-2">
                        <div class="flex items-center grow gap-2.5">
                            <img alt="" class="rounded-full size-9 shrink-0" src="{{ asset('assets/media/avatars/300-1.png') }}" />
                            <div class="flex flex-col">
                                <a class="text-sm font-semibold text-mono hover:text-primary mb-px" href="#">
                                    Esther Howard
                                </a>
                                <a class="hover:text-primary text-2sm text-secondary-foreground" href="#">
                                    esther.howard@gmail.com
                                </a>
                            </div>
                        </div>
                        <select class="kt-select max-w-24" data-kt-select="true">
                            <option>
                                Owner
                            </option>
                            <option selected="">
                                Editor
                            </option>
                            <option>
                                Viewer
                            </option>
                        </select>
                    </div>
                    <div class="flex items-center flex-wrap gap-2">
                        <div class="flex items-center grow gap-2.5">
                            <img alt="" class="rounded-full size-9 shrink-0" src="{{ asset('assets/media/avatars/300-11.png') }}" />
                            <div class="flex flex-col">
                                <a class="text-sm font-semibold text-mono hover:text-primary mb-px" href="#">
                                    Jacob Jones
                                </a>
                                <a class="hover:text-primary text-2sm text-secondary-foreground" href="#">
                                    jacob.jones@gmail.com
                                </a>
                            </div>
                        </div>
                        <select class="kt-select max-w-24" data-kt-select="true">
                            <option>
                                Owner
                            </option>
                            <option>
                                Editor
                            </option>
                            <option selected="">
                                Viewer
                            </option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="border-b border-b-border">
            </div>
            <div class="flex flex-col px-5 gap-4">
                <label class="text-mono font-semibold text-sm">
                    Settings
                </label>
                <div class="flex flex-center justify-between flex-wrap gap-2">
                    <div class="flex flex-center gap-1.5">
                        <i class="ki-filled ki-user text-muted-foreground">
                        </i>
                        <div class="flex flex-center text-secondary-foreground font-medium text-xs">
                            Anyone at
                            <a class="text-xs font-medium link mx-1" href="#">
                                KeenThemes
                            </a>
                            can view
                        </div>
                    </div>
                    <button class="kt-link kt-link-sm kt-link-underlined kt-link-dashed">
                        Change Access
                    </button>
                </div>
                <div class="flex flex-center justify-between flex-wrap gap-2 mb-2.5">
                    <div class="flex flex-center gap-1.5">
                        <i class="ki-filled ki-icon text-muted-foreground">
                        </i>
                        <div class="flex flex-center text-secondary-foreground font-medium text-xs">
                            Anyone with link can edit
                        </div>
                    </div>
                    <button class="kt-link kt-link-sm kt-link-underlined kt-link-dashed">
                        Set Password
                    </button>
                </div>
                <button class="kt-btn kt-btn-primary justify-center">
                    Done
                </button>
            </div>
        </div>
    </div>
</div>
<div class="kt-modal" data-kt-modal="true" id="report_user_modal">
    <div class="kt-modal-content max-w-[500px] top-[15%]">
        <div class="kt-modal-header">
            <h3 class="kt-modal-title">
                Report User
            </h3>
            <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost shrink-0" data-kt-modal-dismiss="true">
                <i class="ki-filled ki-cross">
                </i>
            </button>
        </div>
        <div class="kt-modal-body p-0">
            <div class="p-5">
                <div class="grid place-items-center gap-1">
                    <div class="flex justify-center items-center rounded-full">
                        <img class="rounded-full max-h-[55px] max-w-full" src="{{ asset('assets/media/avatars/300-1.png') }}" />
                    </div>
                    <div class="flex items-center justify-center gap-1">
                        <a class="hover:text-primary text-sm leading-5 font-semibold text-mono" href="#">
                            Jenny Klabber
                        </a>
                        <i class="ki-filled ki-double-check-circle"></i>
                    </div>
                </div>
            </div>
            <div class="border-b border-b-border">
            </div>
            <div class="flex flex-col gap-5 p-5">
                <div class="text-sm text-mono font-semibold">
                    Let us know why you’re reporing this person
                </div>
                <div class="flex flex-col gap-3.5">
                    <label class="kt-form-label flex items-center gap-2.5">
                        <input checked="" class="kt-radio radio-sm" name="report-option" type="radio" value="1" />
                        <div class="flex flex-col gap-0.5">
                            <div class="text-sm font-semibold text-mono">
                                Impersonation
                            </div>
                            <div class="text-sm font-medium text-secondary-foreground">
                                It looks like this profile might be impersonating someone else
                            </div>
                        </div>
                    </label>
                    <label class="kt-form-label flex items-center gap-2.5">
                        <input checked="" class="kt-radio radio-sm" name="report-option" type="radio" value="2" />
                        <div class="flex flex-col gap-0.5">
                            <div class="text-sm font-semibold text-mono">
                                Spammy
                            </div>
                            <div class="text-sm font-medium text-secondary-foreground">
                                This person profile, comments or posts contain misleading text
                            </div>
                        </div>
                    </label>
                    <label class="kt-form-label flex items-center gap-2.5">
                        <input checked="" class="kt-radio radio-sm" name="report-option" type="radio" value="3" />
                        <div class="flex flex-col gap-0.5">
                            <div class="text-sm font-semibold text-mono">
                                Off bumble behavior
                            </div>
                            <div class="text-sm font-medium text-secondary-foreground">
                                This person has engaged in behavior that is abusive, bullying
                            </div>
                        </div>
                    </label>
                    <label class="kt-form-label flex items-center gap-2.5">
                        <input checked="" class="kt-radio radio-sm" name="report-option" type="radio" value="4" />
                        <div class="flex flex-col gap-0.5">
                            <div class="text-sm font-semibold text-mono">
                                Something else
                            </div>
                            <div class="text-sm font-medium text-secondary-foreground">
                                None of the reasons listed above are suitable
                            </div>
                        </div>
                    </label>
                </div>
            </div>
            <div class="border-b border-b-border">
            </div>
            <div class="text-2sm font-medium text-center text-foreground p-5">
                Don't worry, your report is completely anonymous; the person you're
                <br />
                reporting will not be informed that you've submitted it
            </div>
            <div class="border-b border-b-border">
            </div>
            <div class="flex items-center gap-2.5 justify-end p-5" id="report_user_modal">
                <button class="kt-btn kt-btn-primary">
                    Report this person
                </button>
                <button class="kt-btn kt-btn-outline" data-kt-modal-dismiss="true">
                    Cancel
                </button>
            </div>
        </div>
    </div>
</div>