@extends('layouts.backend.base')

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Usuarios Logueados en Tiempo Real</h3>
    </div>
    <div class="card-body">
        
        <!-- Mensajes Flash -->
        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <table class="table table-row-bordered">
            <thead>
                <tr>
                    <th>Usuario</th>
                    <th>Rol</th>
                    <th>IP / Navegador</th>
                    <th>Inicio de Sesión</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sesiones as $s)
                <tr>
                    <td>
                        <div class="d-flex align-items-center">
                            <!-- Avatar o Inicial -->
                            <div class="symbol symbol-45px me-5">
                                <span class="symbol-label bg-light-primary text-primary fw-bold">
                                    {{ substr($s->usuario->nombres, 0, 1) }}
                                </span>
                            </div>
                            <div>
                                <a href="#" class="text-dark fw-bold text-hover-primary fs-6">{{ $s->usuario->nombres }}</a>
                                <span class="text-muted d-block fw-semibold">{{ $s->usuario->correo }}</span>
                            </div>
                        </div>
                    </td>
                    <td>
                        {{-- Mostrar roles (iterando la relación) --}}
                        @foreach($s->usuario->roles as $rol)
                            <span class="badge badge-light-success">{{ $rol->name }}</span>
                        @endforeach
                    </td>
                    <td>
                        <span class="d-block">{{ $s->ip_address }}</span>
                        <span class="text-muted text-small">{{ Str::limit($s->user_agent, 40) }}</span>
                    </td>
                    <td>
                        {{ $s->created_at->diffForHumans() }}
                    </td>
                    <td>
                        <!-- Botón para expulsar -->
                        <!-- Ocultamos el botón si es mi propia sesión actual -->
                        @if($s->session_id !== session()->getId())
                            <form action="{{ route('admin.sessions.destroy', $s->id) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">
                                    Desconectar
                                </button>
                            </form>
                        @else
                            <span class="badge badge-light-info">Tú</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        
        @if($sesiones->isEmpty())
            <div class="text-center p-10">No hay otros usuarios conectados.</div>
        @endif
    </div>
</div>
@endsection