@if (session('status'))
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_status">
      <div class="kt-modal-content max-w-[500px] w-full">
       <div class="kt-modal-header justify-end border-0 pt-5">
        <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
       <div class="kt-modal-body flex flex-col items-center pt-0 pb-10">
        <h3 class="text-lg font-medium text-mono text-center mb-3">
         status
        </h3>
        <div class="text-sm text-center text-secondary-foreground mb-7">
         {{ session('status') }}
         <br/>
        </div>
        <button class="kt-btn kt-btn-primary flex justify-center" data-kt-modal-dismiss="true">
         Ok
        </button>
       </div>
      </div>
     </div>
     <script>
      window.onload = () => {
        const modalEl = KTDom.getElement('#modal_status');
        const modal = KTModal.getInstance(modalEl);
        modal?.show();
      };
     </script>
@endif

@if (session('warning'))
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_warning">
      <div class="kt-modal-content max-w-[500px] w-full">
       <div class="kt-modal-header justify-end border-0 pt-5">
        <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
       <div class="kt-modal-body flex flex-col items-center pt-0 pb-10">
        <h3 class="text-lg font-medium text-mono text-center mb-3">
         warning
        </h3>
        <div class="text-sm text-center text-secondary-foreground mb-7">
         {{ session('warning') }}
         <br/>
        </div>
        <button class="kt-btn kt-btn-primary flex justify-center" data-kt-modal-dismiss="true">
         Ok
        </button>
       </div>
      </div>
     </div>
     <script>
      window.onload = () => {
        const modalEl = KTDom.getElement('#modal_warning');
        const modal = KTModal.getInstance(modalEl);
        modal?.show();
      };
     </script>
@endif

@if ($errors->any())
     <div class="kt-modal kt-modal-center" data-kt-modal="true" id="modal_errors">
      <div class="kt-modal-content max-w-[500px] w-full">
       <div class="kt-modal-header justify-end border-0 pt-5">
        <button class="kt-btn kt-btn-sm kt-btn-icon kt-btn-outline" data-kt-modal-dismiss="true">
         <i class="ki-filled ki-cross">
         </i>
        </button>
       </div>
       <div class="kt-modal-body flex flex-col items-center pt-0 pb-10">
        <h3 class="text-lg font-medium text-mono text-center mb-3">
         errors
        </h3>
        <div class="text-sm text-center text-secondary-foreground mb-7">
            <ul class="mt-1.5 list-disc list-inside ps-8">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
         <br/>
        </div>
        <button class="kt-btn kt-btn-primary flex justify-center" data-kt-modal-dismiss="true">
         Ok
        </button>
       </div>
      </div>
     </div>
     <script>
      window.onload = () => {
        const modalEl = KTDom.getElement('#modal_errors');
        const modal = KTModal.getInstance(modalEl);
        modal?.show();
      };
     </script>
@endif

     <!-- Container -->
     <div class="kt-container-fixed" id="contentContainer">
     </div>
     <!-- End of Container -->
     <div class="flex items-center flex-wrap md:flex-nowrap lg:items-end justify-between border-b border-b-border gap-3 lg:gap-6 mb-5 lg:mb-10">
     </div>
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Perfil del usuario
        </h1>
        <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
         Configura los datos de tu usuario relacionados a tu cuenta
        </div>
       </div>
      </div>
     </div>
     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex grow gap-5 lg:gap-7.5">
        <!-- Menu -->
       <div class="hidden lg:block w-[230px] shrink-0">
        <div class="w-[230px]" data-kt-sticky="true" data-kt-sticky-animation="true" data-kt-sticky-class="fixed z-4 left-auto top-[calc(var(--header-height)+1rem)]" data-kt-sticky-name="scrollspy" data-kt-sticky-offset="200" data-kt-sticky-target="body">
         <div class="flex flex-col grow relative before:absolute before:left-[11px] before:top-0 before:bottom-0 before:border-l before:border-border" data-kt-scrollspy="true" data-kt-scrollspy-offset="110px" data-kt-scrollspy-target="body">
          <a class="flex items-center rounded-lg pl-2.5 pr-2.5 py-2.5 gap-1.5 active border border-transparent text-sm text-foreground hover:text-primary hover:font-medium kt-scrollspy-active:bg-secondary-active kt-scrollspy-active:text-primary kt-scrollspy-active:font-medium hover:rounded-lg" data-kt-scrollspy-anchor="true" href="#basic_settings">
           <span class="flex w-1.5 relative before:absolute before:top-0 before:size-1.5 before:rounded-full before:-translate-x-2/4 before:-translate-y-2/4 kt-scrollspy-active:before:bg-primary">
           </span>
           Configuración básica
          </a>
          <div class="flex flex-col">
           <div class="pl-6 pr-2.5 py-2.5 text-sm font-semibold text-mono">
            Datos principales
           </div>
           <div class="flex flex-col">
            <a class="flex items-center rounded-lg pl-2.5 pr-2.5 py-2.5 gap-3.5 border border-transparent text-sm text-foreground hover:text-primary hover:font-medium kt-scrollspy-active:bg-secondary-active kt-scrollspy-active:text-primary kt-scrollspy-active:font-medium hover:rounded-lg" data-kt-scrollspy-anchor="true" href="#auth_email">
             <span class="flex w-1.5 relative before:absolute before:top-0 before:size-1.5 before:rounded-full before:-translate-x-2/4 before:-translate-y-2/4 kt-scrollspy-active:before:bg-primary">
             </span>
             Correo electrónico
            </a>
            <a class="flex items-center rounded-lg pl-2.5 pr-2.5 py-2.5 gap-3.5 border border-transparent text-sm text-foreground hover:text-primary hover:font-medium kt-scrollspy-active:bg-secondary-active kt-scrollspy-active:text-primary kt-scrollspy-active:font-medium hover:rounded-lg" data-kt-scrollspy-anchor="true" href="#auth_password">
             <span class="flex w-1.5 relative before:absolute before:top-0 before:size-1.5 before:rounded-full before:-translate-x-2/4 before:-translate-y-2/4 kt-scrollspy-active:before:bg-primary">
             </span>
             Contraseña
            </a>
           </div>
          </div>
          <div class="flex flex-col">
           <div class="pl-6 pr-2.5 py-2.5 text-sm font-semibold text-mono">
            Datos adicionales
           </div>
           <div class="flex flex-col">
            <a class="flex items-center rounded-lg pl-2.5 pr-2.5 py-2.5 gap-3.5 border border-transparent text-sm text-foreground hover:text-primary hover:font-medium kt-scrollspy-active:bg-secondary-active kt-scrollspy-active:text-primary kt-scrollspy-active:font-medium hover:rounded-lg" data-kt-scrollspy-anchor="true" href="#advanced_settings_other">
             <span class="flex w-1.5 relative before:absolute before:top-0 before:size-1.5 before:rounded-full before:-translate-x-2/4 before:-translate-y-2/4 kt-scrollspy-active:before:bg-primary">
             </span>
             Otros datos
            </a>
           </div>
           <div class="flex flex-col">
            <a class="flex items-center rounded-lg pl-2.5 pr-2.5 py-2.5 gap-3.5 border border-transparent text-sm text-foreground hover:text-primary hover:font-medium kt-scrollspy-active:bg-secondary-active kt-scrollspy-active:text-primary kt-scrollspy-active:font-medium hover:rounded-lg" data-kt-scrollspy-anchor="true" href="#advanced_settings_preferences">
             <span class="flex w-1.5 relative before:absolute before:top-0 before:size-1.5 before:rounded-full before:-translate-x-2/4 before:-translate-y-2/4 kt-scrollspy-active:before:bg-primary">
             </span>
             Preferencias
            </a>
           </div>
          </div>
         </div>
        </div>
       </div>
       <!-- Fin Menu -->
       <!-- Contenido -->
       <div class="flex flex-col items-stretch grow gap-5 lg:gap-7.5">

        <div class="kt-card pb-2.5"> <!-- Basica -->
         <div class="kt-card-header" id="basic_settings">
          <h3 class="kt-card-title">
           Configuracion básica
          </h3>
         </div>
          <form action="{{ route('profile.update.basic') }}" method="POST" enctype="multipart/form-data">
          @csrf
          @method('PUT')
         <div class="kt-card-content grid gap-5">
          <div class="flex items-center flex-wrap gap-2.5">
           <label class="kt-form-label max-w-56">
            Avatar
           </label>
           <div class="flex items-center justify-between flex-wrap grow gap-2.5">
            <span class="text-sm text-secondary-foreground">
             150x150px JPEG, PNG Image
            </span>
            <div class="kt-image-input size-16" data-kt-image-input="true">
             <input type="file" name="photo" class="form-control mt-3">
             <button class="kt-image-input-remove" data-kt-image-input-remove="true" data-kt-tooltip="true" data-kt-tooltip-placement="right" data-kt-tooltip-trigger="hover" type="button">
              <i class="ki-filled ki-cross">
              </i>
              <span class="kt-tooltip" data-kt-tooltip-content="true">
               Remover avatar
              </span>
             </button>
             <div class="kt-image-input-placeholder border-2 border-green-500 kt-image-input-empty:border-input" data-kt-image-input-placeholder="true" style="background-image:url(assets/media/avatars/blank.png)">
              <!-- Previsualización -->
              @php 
                $avatarUrl = $user->getConfig('avatar') ? asset('storage/'.$user->getConfig('avatar')) : 'default.jpg'; 
              @endphp
              <div class="kt-image-input-preview" data-kt-image-input-preview="true" style="background-image:url('{{ $avatarUrl }}')">
              </div>
              <div class="flex items-center justify-center cursor-pointer h-5 left-0 right-0 bottom-0 bg-black/25 absolute">
               <svg class="fill-border opacity-80" height="12" viewbox="0 0 14 12" width="14" xmlns="http://www.w3.org/2000/svg">
                <path d="M11.6665 2.64585H11.2232C11.0873 2.64749 10.9538 2.61053 10.8382 2.53928C10.7225 2.46803 10.6295 2.36541 10.5698 2.24335L10.0448 1.19918C9.91266 0.931853 9.70808 0.707007 9.45438 0.550249C9.20068 0.393491 8.90806 0.311121 8.60984 0.312517H5.38984C5.09162 0.311121 4.799 0.393491 4.5453 0.550249C4.2916 0.707007 4.08701 0.931853 3.95484 1.19918L3.42984 2.24335C3.37021 2.36541 3.27716 2.46803 3.1615 2.53928C3.04584 2.61053 2.91234 2.64749 2.7765 2.64585H2.33317C1.90772 2.64585 1.49969 2.81486 1.19885 3.1157C0.898014 3.41654 0.729004 3.82457 0.729004 4.25002V10.0834C0.729004 10.5088 0.898014 10.9168 1.19885 11.2177C1.49969 11.5185 1.90772 11.6875 2.33317 11.6875H11.6665C12.092 11.6875 12.5 11.5185 12.8008 11.2177C13.1017 10.9168 13.2707 10.5088 13.2707 10.0834V4.25002C13.2707 3.82457 13.1017 3.41654 12.8008 3.1157C12.5 2.81486 12.092 2.64585 11.6665 2.64585ZM6.99984 9.64585C6.39413 9.64585 5.80203 9.46624 5.2984 9.12973C4.79478 8.79321 4.40225 8.31492 4.17046 7.75532C3.93866 7.19572 3.87802 6.57995 3.99618 5.98589C4.11435 5.39182 4.40602 4.84613 4.83432 4.41784C5.26262 3.98954 5.80831 3.69786 6.40237 3.5797C6.99644 3.46153 7.61221 3.52218 8.1718 3.75397C8.7314 3.98576 9.2097 4.37829 9.54621 4.88192C9.88272 5.38554 10.0623 5.97765 10.0623 6.58335C10.0608 7.3951 9.73765 8.17317 9.16365 8.74716C8.58965 9.32116 7.81159 9.64431 7 9.64585Z">
                </path>
                <path d="M7 8.77087C8.20812 8.77087 9.1875 7.7915 9.1875 6.58337C9.1875 5.37525 8.20812 4.39587 7 4.39587C5.79188 4.39587 4.8125 5.37525 4.8125 6.58337C4.8125 7.7915 5.79188 8.77087 7 8.77087Z">
                </path>
               </svg>
              </div>
             </div>
            </div>
           </div>
          </div>
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label flex items-center gap-1 max-w-56">
             Usuario
            </label>
            <div class="flex flex-col tems-start grow gap-3 w-full">
             <input class="kt-input" type="text" value="{{ $user->usuario }}" readonly disabled/>
              <span class="kt-form-description text-2sm">
               El nombre de usuario no se puede cambiar.
              </span>
            </div>
           </div>
          </div>
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label flex items-center gap-1 max-w-56">
             Nombre
            </label>
            <input name="nombres" class="kt-input" type="text" value="{{ old('nombres', $user->nombres) }}" required />
           </div>
          </div>
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label flex items-center gap-1 max-w-56">
             Apellido Paterno
            </label>
            <input name="apellido_paterno" class="kt-input" type="text" value="{{ old('apellido_paterno', $user->apellido_paterno) }}" required />
           </div>
          </div>
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label flex items-center gap-1 max-w-56">
             Apellido Materno
            </label>
            <input name="apellido_materno" class="kt-input" type="text" value="{{ old('apellido_materno', $user->apellido_materno) }}"/>
           </div>
          </div>
          <div class="flex justify-end pt-2.5">
           <button type="submit" class="kt-btn kt-btn-primary">
            Guardar cambios
           </button>
          </div>
         </div>
         </form>
        </div>

        <div class="kt-card pb-2.5"> <!-- Correo -->
         <div class="kt-card-header" id="auth_email">
          <h3 class="kt-card-title">
           Correo electrónico
          </h3>
         </div>
         <form action="{{ route('profile.update.email') }}" method="POST">
          @csrf
          @method('PUT')
         <div class="kt-card-content grid gap-5 pt-7.5">
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label max-w-56">
             Correo
            </label>
            <input name="correo" class="kt-input" type="email" value="{{ old('correo', $user->correo) }}"/>
           </div>
          </div>
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label max-w-56">
             Confirmar con tu Contraseña Actual
            </label>
            <input type="password" name="password_confirmation_email" class="kt-input" placeholder="Escribe tu contraseña para autorizar el cambio" required  type="text">
            </input>
           </div>
          </div>
          <div class="flex justify-end">
           <button type="submit" class="kt-btn kt-btn-primary">
            Guardar cambios
           </button>
          </div>
         </div>
         </form>
        </div>
        <div class="kt-card"> <!-- Contraseña -->
         <div class="kt-card-header" id="auth_password">
          <h3 class="kt-card-title">
           Contraseña
          </h3>
         </div>
         <form action="{{ route('profile.update.password') }}" method="POST">
          @csrf
          @method('PUT')
         <div class="kt-card-content grid gap-5">
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label max-w-56">
             Contraseña actual
            </label>
            <input type="password" name="current_password" required class="kt-input" placeholder="Su contraseña actual">
            </input>
           </div>
          </div>
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label max-w-56">
             Nueva contraseña
            </label>
            <input  type="password" name="password" required class="kt-input" placeholder="Nueva contraseña">
            </input>
           </div>
          </div>
          <div class="w-full">
           <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
            <label class="kt-form-label max-w-56">
             Confirmar su nueva contraseña
            </label>
            <input type="password" name="password_confirmation" required class="kt-input" placeholder="Confirme su nueva contraseña">
            </input>
           </div>
          </div>
          <div class="flex justify-end pt-2.5">
           <button type="submit" class="kt-btn kt-btn-primary">
            Reestablecer contraseña
           </button>
          </div>
         </div>
        </form>
        </div>
        <div class="kt-card"> <!-- Otros datos -->
         <div class="kt-card-header" id="advanced_settings_other">
          <h3 class="kt-card-title">
           Otros datos
          </h3>
         </div>
          <form action="{{ route('profile.update.additional') }}" method="POST">
          @csrf
          @method('PUT')
         <div class="kt-card-content grid gap-5 lg:py-7.5">
          <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
           <label class="kt-form-label max-w-56">
            Celular
           </label>
           <input name="celular" class="kt-input" type="text" value="{{ old('celular', $user->getConfig('celular')) }}"/>
          </div>
          <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
           <label class="kt-form-label max-w-56">
            Correo alternativo
           </label>
           <input name="correo_alternativo" class="kt-input" type="email" value="{{ old('correo_alternativo', $user->getConfig('correo_alternativo')) }}"/>
          </div>
          <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
           <label class="kt-form-label max-w-56">
            Fecha de nacimiento
           </label>
           <div class="grow">
             <div class="kt-input">
              <i class="ki-filled ki-calendar">
              </i>
              <input type="date" name="fecha_nacimiento" value="{{ old('fecha_nacimiento', $user->getConfig('fecha_nacimiento')) }}" class="grow" data-kt-date-picker="true" data-kt-date-picker-format="dd MMM yyyy" data-kt-date-picker-input-mode="true" data-kt-date-picker-position-to-input="left" id="dob-date-picker" placeholder="Seleccione su fecha de nacimiento" readonly="" type="text">
             </div>
            </div>
          </div>
          <div class="flex justify-end">
           <button type="submit"  class="kt-btn kt-btn-primary">
            Guardar cambios
           </button>
          </div>
         </div>
         </form>
        </div>
        <div class="kt-card"> <!-- Preferencias -->
         <div class="kt-card-header" id="advanced_settings_preferences">
          <h3 class="kt-card-title">
           Preferences
          </h3>
         </div>
         <form action="{{ route('profile.update.preferences') }}" method="POST">
          @csrf
          @method('PUT')
         <div class="kt-card-content grid gap-5 lg:py-7.5">
          <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
           <label class="kt-form-label max-w-56">
            Paginación
           </label>
          <select name="paginacion" class="kt-select" data-kt-select="true" data-placeholder="Selecciona una opción">
              @php $pag = $user->getConfig('paginacion', 10); @endphp
              <option value="10" {{ $pag == 10 ? 'selected' : '' }}>10</option>
              <option value="25" {{ $pag == 25 ? 'selected' : '' }}>25</option>
              <option value="50" {{ $pag == 50 ? 'selected' : '' }}>50</option>
              <option value="100" {{ $pag == 100 ? 'selected' : '' }}>100</option>
          </select>
          </div>
          <div class="flex items-baseline flex-wrap lg:flex-nowrap gap-2.5">
           <label class="kt-form-label max-w-56">
            Zona horaria
           </label>
           <div class="grow">
            <select name="zona_horaria" class="kt-select" data-kt-select="true" data-placeholder="Selecciona una opción">

            {{-- 1. Recuperamos el valor actual del usuario --}}
            @php 
                $valorActual = $user->getConfig('zona_horaria'); 
                // Recuperamos las opciones usando nuestro nuevo Helper
                $opcionesTimezone = \App\Models\Catalogo::getOpciones('SYS_ZONA_HORARIA');
            @endphp

            {{-- 2. Opción por defecto (Placeholder) --}}
            {{-- Si NO tiene valor guardado, mostramos esto seleccionado y deshabilitado --}}
            <option value="" disabled {{ empty($valorActual) ? 'selected' : '' }}>
                Seleccionar Zona Horaria...
            </option>

            {{-- 3. Iteración Dinámica --}}
            @foreach($opcionesTimezone as $opcion)
                <option value="{{ $opcion->valor }}" 
                        {{ $valorActual == $opcion->valor ? 'selected' : '' }}>
                    {{ $opcion->etiqueta }}
                </option>
            @endforeach

            </select>
           </div>
          </div>
          <div class="flex justify-end">
           <button type="submit" class="kt-btn kt-btn-primary">
            Guardar cambios
           </button>
          </div>
         </div>
        </form>
        </div>
       </div>
       <!-- Fin Contenido -->
      </div>
     </div>
     <!-- End of Container -->