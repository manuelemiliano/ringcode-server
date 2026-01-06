    <!-- Header -->
    <header class="kt-header fixed top-0 z-10 start-0 end-0 flex items-stretch shrink-0 bg-background" data-kt-sticky="true" data-kt-sticky-class="border-b border-border" data-kt-sticky-name="header" id="header">
     <!-- Container -->
     <div class="kt-container-fixed flex justify-between items-stretch lg:gap-4" id="headerContainer">
      <!-- Mobile Logo -->
      <div class="flex gap-2.5 lg:hidden items-center -ms-1">
       <a class="shrink-0" href="html/demo1.html">
        <img class="max-h-[25px] w-full" src="assets/media/app/mini-logo.svg"/>
       </a>
       <div class="flex items-center">
        <button class="kt-btn kt-btn-icon kt-btn-ghost" data-kt-drawer-toggle="#sidebar">
         <i class="ki-filled ki-menu">
         </i>
        </button>
       </div>
      </div>
      <!-- End of Mobile Logo -->
      <!-- Breadcrumbs -->
      <div class="flex [.kt-header_&]:below-lg:hidden items-center gap-1.25 text-xs lg:text-sm font-medium mb-2.5 lg:mb-0 [--kt-reparent-target:#contentContainer] lg:[--kt-reparent-target:#headerContainer] [--kt-reparent-mode:prepend] lg:[--kt-reparent-mode:prepend]" data-kt-reparent="true">
       <span class="text-secondary-foreground">
        Store - Client
       </span>
       <i class="ki-filled ki-right text-muted-foreground text-[10px]">
       </i>
       <span class="text-mono font-medium">
        Home
       </span>
      </div>
      <!-- End of Breadcrumbs -->
      <!-- Topbar -->
      <div class="flex items-center gap-2.5">
       <!-- User -->
       <div class="shrink-0" data-kt-dropdown="true" data-kt-dropdown-offset="10px, 10px" data-kt-dropdown-offset-rtl="-20px, 10px" data-kt-dropdown-placement="bottom-end" data-kt-dropdown-placement-rtl="bottom-start" data-kt-dropdown-trigger="click">
        <button class="kt-btn kt-btn-icon kt-btn-ghost size-9 relative rounded-full hover:bg-primary/10 [&.active]:bg-primary/10 hover:[&_i]:text-primary [&.active]:[&_i]:text-primary" data-kt-dropdown-toggle="true">
         <i class="ki-filled ki-profile-circle text-xl">
         </i>
        </button>
        <div class="kt-dropdown-menu w-[250px]" data-kt-dropdown-menu="true">
         <div class="flex items-center justify-between px-2.5 py-1.5 gap-1.5">
          <div class="flex items-center gap-2">
           <img alt="" class="size-9 shrink-0 rounded-full border-2 border-green-500" src="assets/media/avatars/300-2.png"/>
           <div class="flex flex-col gap-1.5">
            <span class="text-sm text-foreground font-semibold leading-none">
             Cody Fisher
            </span>
            <a class="text-xs text-secondary-foreground hover:text-primary font-medium leading-none" href="html/demo1/account/home/get-started.html">
             c.fisher@gmail.com
            </a>
           </div>
          </div>
          <span class="kt-badge kt-badge-sm kt-badge-primary kt-badge-outline">
           Pro
          </span>
         </div>
         <ul class="kt-dropdown-menu-sub">
          <li>
           <div class="kt-dropdown-menu-separator">
           </div>
          </li>
          <li>
           <a class="kt-dropdown-menu-link" href="html/demo1/public-profile/profiles/default.html">
            <i class="ki-filled ki-badge">
            </i>
            Public Profile
           </a>
          </li>
          <li>
           <a class="kt-dropdown-menu-link" href="html/demo1/account/home/user-profile.html">
            <i class="ki-filled ki-profile-circle">
            </i>
            My Profile
           </a>
          </li>
          <li data-kt-dropdown="true" data-kt-dropdown-placement="right-start" data-kt-dropdown-trigger="hover">
           <button class="kt-dropdown-menu-toggle" data-kt-dropdown-toggle="true">
            <i class="ki-filled ki-setting-2">
            </i>
            My Account
            <span class="kt-dropdown-menu-indicator">
             <i class="ki-filled ki-right text-xs">
             </i>
            </span>
           </button>
           <div class="kt-dropdown-menu w-[220px]" data-kt-dropdown-menu="true">
            <ul class="kt-dropdown-menu-sub">
             <li>
              <a class="kt-dropdown-menu-link" href="html/demo1/account/home/get-started.html">
               <i class="ki-filled ki-coffee">
               </i>
               Get Started
              </a>
             </li>
             <li>
              <a class="kt-dropdown-menu-link" href="html/demo1/account/home/user-profile.html">
               <i class="ki-filled ki-some-files">
               </i>
               My Profile
              </a>
             </li>
             <li>
              <a class="kt-dropdown-menu-link" href="#">
               <span class="flex items-center gap-2">
                <i class="ki-filled ki-icon">
                </i>
                Billing
               </span>
               <span class="ms-auto inline-flex items-center" data-kt-tooltip="true" data-kt-tooltip-placement="top">
                <i class="ki-filled ki-information-2 text-base text-muted-foreground">
                </i>
                <span class="kt-tooltip" data-kt-tooltip-content="true">
                 Payment and subscription info
                </span>
               </span>
              </a>
             </li>
             <li>
              <a class="kt-dropdown-menu-link" href="html/demo1/account/security/overview.html">
               <i class="ki-filled ki-medal-star">
               </i>
               Security
              </a>
             </li>
             <li>
              <a class="kt-dropdown-menu-link" href="html/demo1/account/members/teams.html">
               <i class="ki-filled ki-setting">
               </i>
               Members & Roles
              </a>
             </li>
             <li>
              <a class="kt-dropdown-menu-link" href="html/demo1/account/integrations.html">
               <i class="ki-filled ki-switch">
               </i>
               Integrations
              </a>
             </li>
             <li>
              <div class="kt-dropdown-menu-separator">
              </div>
             </li>
             <li>
              <a class="kt-dropdown-menu-link" href="html/demo1/account/security/overview.html">
               <span class="flex items-center gap-2">
                <i class="ki-filled ki-shield-tick">
                </i>
                Notifications
               </span>
               <input checked="" class="ms-auto kt-switch" name="check" type="checkbox" value="1"/>
              </a>
             </li>
            </ul>
           </div>
          </li>
          <li>
           <a class="kt-dropdown-menu-link" href="https://devs.keenthemes.com">
            <i class="ki-filled ki-message-programming">
            </i>
            Dev Forum
           </a>
          </li>
          <li data-kt-dropdown="true" data-kt-dropdown-placement="right-start" data-kt-dropdown-trigger="hover">
           <button class="kt-dropdown-menu-toggle py-1" data-kt-dropdown-toggle="true">
            <span class="flex items-center gap-2">
             <i class="ki-filled ki-icon">
             </i>
             Language
            </span>
            <span class="ms-auto kt-badge kt-badge-stroke shrink-0">
             English
             <img alt="" class="inline-block size-3.5 rounded-full" src="assets/media/flags/united-states.svg"/>
            </span>
           </button>
           <div class="kt-dropdown-menu w-[180px]" data-kt-dropdown-menu="true">
            <ul class="kt-dropdown-menu-sub">
             <li class="active">
              <a class="kt-dropdown-menu-link" href="?dir=ltr">
               <span class="flex items-center gap-2">
                <img alt="" class="inline-block size-4 rounded-full" src="assets/media/flags/united-states.svg"/>
                <span class="kt-menu-title">
                 English
                </span>
               </span>
               <i class="ki-solid ki-check-circle ms-auto text-green-500 text-base">
               </i>
              </a>
             </li>
             <li class="">
              <a class="kt-dropdown-menu-link" href="?dir=rtl">
               <span class="flex items-center gap-2">
                <img alt="" class="inline-block size-4 rounded-full" src="assets/media/flags/saudi-arabia.svg"/>
                <span class="kt-menu-title">
                 Arabic(Saudi)
                </span>
               </span>
              </a>
             </li>
             <li class="">
              <a class="kt-dropdown-menu-link" href="?dir=ltr">
               <span class="flex items-center gap-2">
                <img alt="" class="inline-block size-4 rounded-full" src="assets/media/flags/spain.svg"/>
                <span class="kt-menu-title">
                 Spanish
                </span>
               </span>
              </a>
             </li>
             <li class="">
              <a class="kt-dropdown-menu-link" href="?dir=ltr">
               <span class="flex items-center gap-2">
                <img alt="" class="inline-block size-4 rounded-full" src="assets/media/flags/germany.svg"/>
                <span class="kt-menu-title">
                 German
                </span>
               </span>
              </a>
             </li>
             <li class="">
              <a class="kt-dropdown-menu-link" href="?dir=ltr">
               <span class="flex items-center gap-2">
                <img alt="" class="inline-block size-4 rounded-full" src="assets/media/flags/japan.svg"/>
                <span class="kt-menu-title">
                 Japanese
                </span>
               </span>
              </a>
             </li>
            </ul>
           </div>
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
             Dark Mode
            </span>
           </span>
           <input class="kt-switch" data-kt-theme-switch-state="dark" data-kt-theme-switch-toggle="true" name="check" type="checkbox" value="1"/>
          </div>
          <a class="kt-btn kt-btn-outline justify-center w-full" href="html/demo1/authentication/classic/sign-in.html">
           Log out
          </a>
         </div>
        </div>
       </div>
       <!-- End of User -->
       <!--Wishlist-->
       <button class="kt-btn kt-btn-icon kt-btn-ghost size-9 rounded-full hover:bg-primary/10 [&.active]:bg-primary/10 hover:[&_i]:text-primary [&.active]:[&_i]:text-primary" data-kt-drawer-toggle="#drawers_shop_wishlist">
        <i class="ki-filled ki-heart text-xl">
        </i>
       </button>
       <!--Product Wishlist-->
       <div class="hidden kt-drawer kt-drawer-end card flex-col max-w-[90%] w-[600px] top-5 bottom-5 end-5 rounded-xl border border-border" data-kt-drawer="true" data-kt-drawer-container="body" id="drawers_shop_wishlist">
        <div class="kt-card-header px-5">
         <h3 class="kt-card-title">
          Wishlist
         </h3>
         <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost shrink-0" data-kt-drawer-dismiss="true">
          <i class="ki-filled ki-cross text-base">
          </i>
         </button>
        </div>
        <div class="kt-card-content space-y-5 p-5 kt-scrollable-y-auto">
         <div class="kt-card">
          <div class="kt-card-content p-2 pe-5 flex sm:items-center justify-between gap-3.5">
           <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shrink-0 shadow-none">
            <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/11.png"/>
           </div>
           <div class="flex flex-col gap-2 w-full">
            <div class="flex items-center flex-wrap justify-between gap-2.5 -mt-1">
             <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
              Cloud Shift Lightweight Runner Pro Edition
             </a>
            </div>
            <div class="flex items-center flex-wrap justify-between gap-3">
             <div class="flex items-center flex-wrap gap-3">
              <span class="kt-badge kt-badge-warning kt-badge-sm rounded-full gap-1">
               <i class="ki-solid ki-star text-white -mt-0.5">
               </i>
               5.0
              </span>
              <span class="text-xs font-normal text-secondary-foreground">
               Brand:
               <span class="text-xs font-medium text-foreground">
                Nike
               </span>
              </span>
             </div>
             <div class="flex items-center flex-wrap gap-2.5">
              <span class="text-sm font-medium text-mono">
               $120.00
              </span>
              <button class="kt-btn kt-btn-outline kt-btn-sm shrink-0">
               <i class="ki-filled ki-handcart">
               </i>
               Add
              </button>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
            </div>
           </div>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-content p-2 pe-5 flex sm:items-center justify-between gap-3.5">
           <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shrink-0 shadow-none">
            <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/12.png"/>
           </div>
           <div class="flex flex-col gap-2 w-full">
            <div class="flex items-center flex-wrap justify-between gap-2.5 -mt-1">
             <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
              Titan Edge High Impact Stability Lightweight..
             </a>
            </div>
            <div class="flex items-center flex-wrap justify-between gap-3">
             <div class="flex items-center flex-wrap gap-3">
              <span class="kt-badge kt-badge-warning kt-badge-sm rounded-full gap-1">
               <i class="ki-solid ki-star text-white -mt-0.5">
               </i>
               3.9
              </span>
              <span class="text-xs font-normal text-secondary-foreground">
               Brand:
               <span class="text-xs font-medium text-foreground">
                Puma
               </span>
              </span>
             </div>
             <div class="flex items-center flex-wrap gap-2.5">
              <span class="text-sm font-medium text-mono">
               $99.00
              </span>
              <button class="kt-btn kt-btn-outline kt-btn-sm shrink-0">
               <i class="ki-filled ki-handcart">
               </i>
               Add
              </button>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
            </div>
           </div>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-content p-2 pe-5 flex sm:items-center justify-between gap-3.5">
           <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shrink-0 shadow-none">
            <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/13.png"/>
           </div>
           <div class="flex flex-col gap-2 w-full">
            <div class="flex items-center flex-wrap justify-between gap-2.5 -mt-1">
             <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
              Wave Strike Dynamic Boost Sneaker
             </a>
             <span class="kt-badge kt-badge-destructive kt-badge-sm uppercase shrink-0">
              save 25%
             </span>
            </div>
            <div class="flex items-center flex-wrap justify-between gap-3">
             <div class="flex items-center flex-wrap gap-3">
              <span class="kt-badge kt-badge-warning kt-badge-sm rounded-full gap-1">
               <i class="ki-solid ki-star text-white -mt-0.5">
               </i>
               4.6
              </span>
              <span class="text-xs font-normal text-secondary-foreground">
               Brand:
               <span class="text-xs font-medium text-foreground">
                Campers
               </span>
              </span>
             </div>
             <div class="flex items-center flex-wrap gap-2.5">
              <span class="text-xs font-normal text-secondary-foreground line-through">
               {item.label}
              </span>
              <span class="text-sm font-medium text-mono">
               $144.00
              </span>
              <button class="kt-btn kt-btn-outline kt-btn-sm shrink-0">
               <i class="ki-filled ki-handcart">
               </i>
               Add
              </button>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
            </div>
           </div>
          </div>
         </div>
         <div class="kt-card">
          <div class="kt-card-content p-2 pe-5 flex sm:items-center justify-between gap-3.5">
           <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shrink-0 shadow-none">
            <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/15.png"/>
           </div>
           <div class="flex flex-col gap-2 w-full">
            <div class="flex items-center flex-wrap justify-between gap-2.5 -mt-1">
             <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
              Cloud Shift Lightweight Runner Pro Edition
             </a>
            </div>
            <div class="flex items-center flex-wrap justify-between gap-3">
             <div class="flex items-center flex-wrap gap-3">
              <span class="kt-badge kt-badge-warning kt-badge-sm rounded-full gap-1">
               <i class="ki-solid ki-star text-white -mt-0.5">
               </i>
               4.2
              </span>
              <span class="text-xs font-normal text-secondary-foreground">
               Brand:
               <span class="text-xs font-medium text-foreground">
                Puma
               </span>
              </span>
             </div>
             <div class="flex items-center flex-wrap gap-2.5">
              <span class="text-xs font-normal text-secondary-foreground line-through">
               {item.label}
              </span>
              <span class="text-sm font-medium text-mono">
               $230.00
              </span>
              <button class="kt-btn kt-btn-outline kt-btn-sm shrink-0">
               <i class="ki-filled ki-handcart">
               </i>
               Add
              </button>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
            </div>
           </div>
          </div>
         </div>
        </div>
        <div class="kt-card-footer px-5">
         <button class="kt-btn kt-btn-outline grow">
          Remove all
         </button>
        </div>
       </div>
       <!--End of Wishlist Drawer-->
       <!--End of Wishlist-->
       <!--Cart-->
       <div class="flex items-center gap-2">
        <button class="kt-btn kt-btn-icon kt-btn-ghost size-9 relative rounded-full hover:bg-primary/10 [&.active]:bg-primary/10 hover:[&_i]:text-primary [&.active]:[&_i]:text-primary" data-kt-drawer-toggle="#drawers_shop_cart">
         <i class="ki-filled ki-handcart text-xl">
         </i>
         <span class="kt-badge kt-badge-xs kt-badge-success rounded-full absolute -end-1 -top-0.5">
          7
         </span>
        </button>
        <!--Cart Drawer-->
        <div class="hidden kt-drawer kt-drawer-end card flex-col max-w-[90%] w-[600px] top-5 bottom-5 end-5 rounded-xl border border-border" data-kt-drawer="true" data-kt-drawer-container="body" id="drawers_shop_cart">
         <div class="kt-card-header px-5">
          <h3 class="kt-card-title">
           Cart
          </h3>
          <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost shrink-0" data-kt-drawer-dismiss="true">
           <i class="ki-filled ki-cross text-base">
           </i>
          </button>
         </div>
         <div class="kt-card-content space-y-5 p-5 kt-scrollable-y-auto">
          <div class="kt-card">
           <div class="kt-card-content p-2 pe-5 flex items-center flex-wrap w-full justify-between gap-3.5">
            <div class="flex md:items-center gap-4">
             <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shadow-none">
              <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/11.png"/>
             </div>
             <div class="flex flex-col sm:justify-end gap-2.5 -mt-1">
              <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
               Cloud Shift Lightweight Runner Pro Edition
              </a>
              <div class="flex items-center gap-2">
               <span class="text-xs font-normal text-secondary-foreground">
                SKU:
                <span class="text-xs font-medium text-foreground">
                 BT-A1-YLW-8
                </span>
               </span>
              </div>
             </div>
            </div>
            <div class="flex sm:justify-end flex-col gap-3">
             <div class="flex items-center sm:justify-end gap-2">
              <select class="kt-select kt-select-sm w-[60px] bg-background" data-kt-select="true" data-kt-select-dropdown-container="body" name="kt-select">
               <option selected="" value="1">
                1
               </option>
               <option value="2">
                3
               </option>
               <option value="3">
                6
               </option>
               <option value="4">
                9
               </option>
              </select>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
             <div class="flex items-center sm:justify-end gap-3">
              <span class="text-sm font-semibold text-mono">
               $120.00
              </span>
             </div>
            </div>
           </div>
          </div>
          <div class="kt-card">
           <div class="kt-card-content p-2 pe-5 flex items-center flex-wrap w-full justify-between gap-3.5">
            <div class="flex md:items-center gap-4">
             <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shadow-none">
              <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/12.png"/>
             </div>
             <div class="flex flex-col sm:justify-end gap-2.5 -mt-1">
              <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
               Titan Edge High Impact Stability Lightweight..
              </a>
              <div class="flex items-center gap-2">
               <span class="text-xs font-normal text-secondary-foreground">
                SKU:
                <span class="text-xs font-medium text-foreground">
                 SNK-888-RED-42
                </span>
               </span>
              </div>
             </div>
            </div>
            <div class="flex sm:justify-end flex-col gap-3">
             <div class="flex items-center sm:justify-end gap-2">
              <select class="kt-select kt-select-sm w-[60px] bg-background" data-kt-select="true" data-kt-select-dropdown-container="body" name="kt-select">
               <option selected="" value="1">
                1
               </option>
               <option value="2">
                3
               </option>
               <option value="3">
                6
               </option>
               <option value="4">
                9
               </option>
              </select>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
             <div class="flex items-center sm:justify-end gap-3">
              <span class="text-sm font-semibold text-mono">
               $99.00
              </span>
             </div>
            </div>
           </div>
          </div>
          <div class="kt-card">
           <div class="kt-card-content p-2 pe-5 flex items-center flex-wrap w-full justify-between gap-3.5">
            <div class="flex md:items-center gap-4">
             <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shadow-none">
              <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/13.png"/>
             </div>
             <div class="flex flex-col sm:justify-end gap-2.5 -mt-1">
              <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
               Cloud Shift Lightweight Runner Pro Edition
              </a>
              <div class="flex items-center gap-2">
               <span class="text-xs font-normal text-secondary-foreground">
                SKU:
                <span class="text-xs font-medium text-foreground">
                 SD-999-TAN-38
                </span>
               </span>
              </div>
             </div>
            </div>
            <div class="flex sm:justify-end flex-col gap-3">
             <div class="flex items-center sm:justify-end gap-2">
              <select class="kt-select kt-select-sm w-[60px] bg-background" data-kt-select="true" data-kt-select-dropdown-container="body" name="kt-select">
               <option selected="" value="1">
                1
               </option>
               <option value="2">
                3
               </option>
               <option value="3">
                6
               </option>
               <option value="4">
                9
               </option>
              </select>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
             <div class="flex items-center sm:justify-end gap-3">
              <span class="text-sm font-semibold text-mono">
               $120.00
              </span>
             </div>
            </div>
           </div>
          </div>
          <div class="kt-card">
           <div class="kt-card-content p-2 pe-5 flex items-center flex-wrap w-full justify-between gap-3.5">
            <div class="flex md:items-center gap-4">
             <div class="kt-card flex items-center justify-center bg-accent/50 h-[70px] w-[90px] shadow-none">
              <img alt="img" class="h-[70px]" src="assets/media/store/client/600x600/15.png"/>
             </div>
             <div class="flex flex-col sm:justify-end gap-2.5 -mt-1">
              <a class="hover:text-primary text-sm font-medium text-mono leading-5.5" href="#">
               Wave Strike Dynamic Boost Sneaker
              </a>
              <div class="flex items-center gap-2">
               <span class="text-xs font-normal text-secondary-foreground">
                SKU:
                <span class="text-xs font-medium text-foreground">
                 BT-444-BRN-7
                </span>
               </span>
               <span class="kt-badge kt-badge-destructive kt-badge-sm uppercase">
                save 25%
               </span>
              </div>
             </div>
            </div>
            <div class="flex sm:justify-end flex-col gap-3">
             <div class="flex items-center sm:justify-end gap-2">
              <select class="kt-select kt-select-sm w-[60px] bg-background" data-kt-select="true" data-kt-select-dropdown-container="body" name="kt-select">
               <option selected="" value="1">
                1
               </option>
               <option value="2">
                3
               </option>
               <option value="3">
                6
               </option>
               <option value="4">
                9
               </option>
              </select>
              <button class="kt-btn kt-btn-icon kt-btn-outline kt-btn-sm">
               <i class="ki-filled ki-trash">
               </i>
              </button>
             </div>
             <div class="flex items-center sm:justify-end gap-3">
              <span class="text-sm font-normal text-secondary-foreground line-through">
               $179.00
              </span>
              <span class="text-sm font-semibold text-mono">
               $144.00
              </span>
             </div>
            </div>
           </div>
          </div>
          <div class="flex items-center justify-end border-none rounded-md bg-accent/50 gap-5 py-2 px-3 !mt-[30px]">
           <span class="text-sm font-medium text-mono">
            Total
           </span>
           <span class="text-sm font-semibold text-mono">
            $492.00
           </span>
          </div>
         </div>
         <div class="kt-card-footer p-5 flex gap-3">
          <button class="kt-btn kt-btn-outline">
           Clear Cart
          </button>
          <button class="kt-btn kt-btn-primary grow">
           <i class="ki-filled ki-handcart">
           </i>
           Checkout
          </button>
         </div>
        </div>
        <!--End of Cart Drawer-->
        <div class="flex flex-col">
         <span class="text-xs font-medium text-secondary-foreground">
          Total
         </span>
         <span class="text-xs font-medium text-mono">
          $94.56
         </span>
        </div>
       </div>
       <!--End of Cart-->
       <!--Product Details Drawer-->
       <div class="hidden kt-drawer kt-drawer-end kt-card flex-col max-w-[90%] w-[520px] top-5 bottom-5 end-5 rounded-xl border border-border" data-kt-drawer="true" data-kt-drawer-container="body" id="drawers_shop_product_details">
        <div class="kt-card-header px-5">
         <h3 class="kt-card-title">
          Product Details
         </h3>
         <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost shrink-0" data-kt-drawer-dismiss="true">
          <i class="ki-filled ki-cross text-base">
          </i>
         </button>
        </div>
        <div class="kt-card-content flex flex-col space-y-3 p-5 kt-scrollable-y-auto">
         <div class="kt-card relative items-center justify-center bg-accent/50 mb-6.5 h-[280px] shadow-none">
          <span class="kt-badge kt-badge-destructive kt-badge-sm absolute top-4 end-4 uppercase">
           save 40%
          </span>
          <img alt="" class="size-80" src="assets/media/store/client/600x600/1.png"/>
          <div class="kt-card absolute items-center justify-center bg-background w-[75px] h-[45px] overflow-hidden rounded-sm bottom-4 end-4">
           <img alt="" class="dark:hidden" src="assets/media/brand-logos/nike-light.svg"/>
           <img alt="" class="hidden dark:block" src="assets/media/brand-logos/nike-dark.svg"/>
          </div>
         </div>
         <span class="text-base font-medium text-mono">
          Cloud Shift Lightweight Runner Pro Edition
         </span>
         <span class="text-sm font-normal text-foreground block mb-7">
          Lightweight and stylish, these sneakers offer all-day comfort with breathable mesh, 
      cushioned soles, and a durable grip. Perfect for casual wear, workouts, 
      or daily adventures. Available in multiple colors and sizes.
         </span>
         <div class="flex flex-col gap-2.5 lg:mb-11">
          <div class="flex items-center gap-2.5">
           <span class="text-xs font-normal text-foreground min-w-14 xl:min-w-24 shrink-0">
            Avaibilaty
           </span>
           <div>
            <span class="kt-badge kt-badge-success kt-badge-sm">
             In Stock
            </span>
           </div>
          </div>
          <div class="flex items-center gap-2.5">
           <span class="text-xs font-normal text-foreground min-w-14 xl:min-w-24 shrink-0">
            SKU
           </span>
           <div>
            <span class="text-xs font-medium text-foreground">
             SH-001-BLK-42
            </span>
           </div>
          </div>
          <div class="flex items-center gap-2.5">
           <span class="text-xs font-normal text-foreground min-w-14 xl:min-w-24 shrink-0">
            Category
           </span>
           <div>
            <span class="text-xs font-medium text-foreground">
             Sneakers
            </span>
           </div>
          </div>
          <div class="flex items-center gap-2.5">
           <span class="text-xs font-normal text-foreground min-w-14 xl:min-w-24 shrink-0">
            Rating
           </span>
           <div>
            <div class="kt-rating">
             <div class="kt-rating-label checked">
              <i class="kt-rating-on ki-solid ki-star text-base leading-none">
              </i>
              <i class="kt-rating-off ki-outline ki-star text-base leading-none">
              </i>
             </div>
             <div class="kt-rating-label checked">
              <i class="kt-rating-on ki-solid ki-star text-base leading-none">
              </i>
              <i class="kt-rating-off ki-outline ki-star text-base leading-none">
              </i>
             </div>
             <div class="kt-rating-label checked">
              <i class="kt-rating-on ki-solid ki-star text-base leading-none">
              </i>
              <i class="kt-rating-off ki-outline ki-star text-base leading-none">
              </i>
             </div>
             <div class="kt-rating-label checked">
              <i class="kt-rating-on ki-solid ki-star text-base leading-none">
              </i>
              <i class="kt-rating-off ki-outline ki-star text-base leading-none">
              </i>
             </div>
             <div class="kt-rating-label checked">
              <i class="kt-rating-on ki-solid ki-star text-base leading-none">
              </i>
              <i class="kt-rating-off ki-outline ki-star text-base leading-none">
              </i>
             </div>
            </div>
           </div>
          </div>
          <div class="flex items-center gap-2.5">
           <span class="text-xs font-normal text-foreground min-w-14 xl:min-w-24 shrink-0">
            Mor Info
           </span>
           <div>
            <span class="text-xs font-normal text-foreground">
             10g powder, powder measure & water dispensing bottle (empty)
            </span>
           </div>
          </div>
         </div>
         <div class="flex items-center justify-end gap-2">
          <span class="text-base font-normal text-secondary-foreground line-through">
           $140.00
          </span>
          <span class="text-lg font-medium text-mono">
           $99.00
          </span>
         </div>
        </div>
        <div class="kt-card-footer px-5">
         <button class="kt-btn kt-btn-primary grow">
          <i class="ki-filled ki-handcart">
          </i>
          Add to Cart
         </button>
        </div>
       </div>
       <!--End of Product Details Drawer-->
      </div>
      <!-- End of Topbar -->
     </div>
     <!-- End of Container -->
    </header>
    <!-- End of Header -->