    <!-- Content -->
    <main class="grow pt-5" id="content" role="content">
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
             @foreach($sesiones as $s)
             <tr>
              <td>
               <div class="flex items-center gap-2.5">
                <img alt="" class="rounded-full size-7 shrink-0" src="assets/media/avatars/300-3.png">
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
             @endforeach
            </tbody>
           </table>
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
    </main>
    <!-- End of Content -->