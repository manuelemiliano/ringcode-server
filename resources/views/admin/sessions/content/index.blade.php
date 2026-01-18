@push('custom_css')
<style>
    /* Definición de la animación */
    @keyframes fadeGreenToWhite {
        0% { background-color: #d1fae5; } /* Verde claro (Tailwind green-100) */
        100% { background-color: transparent; }
    }

    /* Clase que aplicaremos */
    .row-highlight {
        animation: fadeGreenToWhite 3s ease-out forwards;
    }
</style>
@endpush

     <!-- Container -->
     <div class="kt-container-fixed" id="contentContainer">
     </div>
     <!-- End of Container -->
     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h1 class="text-xl font-medium leading-none text-mono">
         Usuarios Logueados en Tiempo Real
        </h1>
       </div>
      </div>
     </div>
     <!-- End of Container -->

     <div class="kt-container-fixed">
      <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
       <div class="flex flex-col justify-center gap-2">
        <h3 class="kt-card-title text-sm">
        Usuarios con sesion activa:
        </h3>
       </div>
       <div class="flex items-center gap-2.5">
        <form action="{{ route('admin.sessions.index') }}" method="GET" class="d-flex align-items-center position-relative my-1">
            <div class="flex flex-wrap gap-2 lg:gap-5">
                <div class="flex">  
                    <!-- Input -->
                    <label class="kt-input">
                        <i class="ki-filled ki-magnifier"></i>
                        <input type="text" name="search" 
                        value="{{ request('search') }}" 
                        class="form-control form-control-solid w-250px ps-14" 
                        placeholder="Buscar por nombre, correo o IP..." />
                    </label>
                </div>
            </div>
        </form>
        </div>
      </div>
     </div>



     <!-- Container -->
     <div class="kt-container-fixed">
      <div class="grid gap-5 lg:gap-7.5">
       <div class="kt-card kt-card-grid min-w-full">
        <div class="kt-card-content">
         <div class="grid" data-kt-datatable="true" data-kt-datatable-page-size="10">
          <div class="kt-scrollable-x-auto">
           <table class="kt-table table-auto kt-table-border" data-kt-datatable-table="true">
            <thead>
             <tr>
              <th class="min-w-[300px]">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Usuario
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[200px]">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Rol
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[175px]">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 IP / Navegador
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[175px]">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Inicio de Sesión
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
              <th class="min-w-[137px]">
               <span class="kt-table-col">
                <span class="kt-table-col-label">
                 Acción
                </span>
                <span class="kt-table-col-sort">
                </span>
               </span>
              </th>
             </tr>
            </thead>
            <tbody>
             @forelse($sesiones as $s)
             <tr class="{{ request('highlight') == $s->usuario_id ? 'row-highlight' : '' }}">
              <td>
               <div class="flex items-center gap-2.5">
                <img alt="" class="rounded-full size-7 shrink-0" src="{{ asset('assets/media/avatars/300-3.png') }}">
                 <div class="flex flex-col">
                  {{ substr($s->usuario->nombres, 0, 1) }}
                 </div>
                 <div>
                    <a href="#" class="text-dark fw-bold text-hover-primary fs-6">{{ $s->usuario->nombres }}</a>
                    <span class="text-muted d-block fw-semibold">{{ $s->usuario->correo }}</span>
                </div>
                </img>
               </div>
              </td>
              <td>
               <div class="flex flex-wrap gap-1.5">
                {{-- Mostrar roles (iterando la relación) --}}
                @foreach($s->usuario->roles as $rol)
                    <span class="kt-badge kt-badge-outline">
                    {{ $rol->name }}
                    </span>
                @endforeach
               </div>
              </td>
              <td>
               <div class="flex flex-col">
                <span class="text-sm text-foreground font-medium">
                 <span class="d-block">{{ $s->ip_address }}</span>
                </span>
                <span class="text-xs text-secondary-foreground">
                 <span class="text-muted text-small">{{ Str::limit($s->user_agent, 40) }}</span>
                </span>
               </div>
              </td>
              <td class="text-foreground font-medium">
               {{ $s->created_at->diffForHumans() }}
              </td>
              <td>
               <div class="flex justify-center">

                @if($s->session_id !== session()->getId())
                    <form action="{{ route('admin.sessions.destroy', $s->id) }}" method="POST">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="kt-link kt-link-underlined kt-link-dashed">
                            Desconectar
                        </button>
                    </form>
                @else
                    <span class="badge badge-light-info">Tú</span>
                @endif

               </div>
              </td>
             </tr>

                {{-- BLOQUE VACÍO: Se ejecuta si no hay resultados --}}
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="flex items-center gap-2.5">
                                <div>
                                    <span class="text-muted d-block fw-semibold">No hay resultados</span>
                                </div>
                                </img>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
           </table>

            <!-- Mensaje si no hay resultados en la búsqueda -->
            @if($sesiones->isEmpty())
                <div class="text-center p-10 text-muted">
                    @if(request('search'))
                        <div class="flex flex-wrap items-center gap-5 justify-between">
                            <div class="flex flex-col gap-1">
                                <div class="flex items-center gap-2.5">
                                    <h2 class="text-2xl font-semibold text-mono">
                                        {{ request('search') }}
                                    </h2>
                                </div>
                                <p class="text-sm text-secondary-foreground">
                                    No se encontraron sesiones que coincidan
                                </p>
                            </div>
                            <div class="flex gap-2.5">
                                <a class="kt-btn kt-btn-primary" href="{{ route('admin.sessions.index') }}">
                                    Limpiar búsqueda
                                </a>
                            </div>
                        </div>
                    @else
                        <div class="flex flex-wrap items-center gap-5 justify-between">
                            <div class="flex flex-col gap-1">
                                <div class="flex items-center gap-2.5">
                                    <h2 class="text-2xl font-semibold text-mono">
                                        No hay usuarios conectados
                                    </h2>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

          </div>
          <div class="kt-card-footer justify-center md:justify-between flex-col md:flex-row gap-5 text-secondary-foreground text-sm font-medium">
           <div class="flex items-center gap-2 order-2 md:order-1">
            Show
            <select class="kt-select w-16" data-kt-datatable-size="true" data-kt-select="" name="perpage">
            </select>
            per page
           </div>
           <div class="flex items-center gap-4 order-1 md:order-2">
            <span data-kt-datatable-info="true">
            </span>
            <div class="kt-datatable-pagination" data-kt-datatable-pagination="true">
            </div>
           </div>
          </div>
         </div>
        </div>
       </div>
      </div>
     </div>
     <!-- End of Container -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.Echo) {
            // Escuchamos el canal privado 'admin.sessions'
            window.Echo.private('admin.sessions')
                .listen('.sessions.updated', (e) => {
                    console.log('Cambio en sesiones:', e);

                    // 1. Notificación Visual
                    let variant = 'info';
                    if (e.type === 'login') variant = 'success';
                    if (e.type === 'kill') variant = 'warning';

                    // Si tienes KTToast configurado
                    if (typeof KTToast !== 'undefined') {
                        KTToast.show({
                            message: e.message,
                            variant: variant,
                        });
                    }

                    // 2. Recarga Automática de la Tabla
                    // Como es Blade normal, recargamos la página para ver los cambios
                    // (Opcional: Puedes poner un pequeño delay para que se vea el toast)
                    // LÓGICA DE RECARGA CON HIGHLIGHT
                    setTimeout(() => {
                        if (e.type === 'login' && e.userId) {
                            // Construimos la URL actual + el parámetro highlight
                            const url = new URL(window.location.href);
                            url.searchParams.set('highlight', e.userId);
                            window.location.href = url.toString();
                        } else {
                            // Recarga normal para otros eventos
                            window.location.reload();
                        }
                    }, 1000);
                });
        }
    });
</script>