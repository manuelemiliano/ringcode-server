{{-- 1. Decidimos qué layout usar DENTRO de la directiva --}}
@extends(auth()->check() ? 'layouts.backend.base' : 'layouts.blank')

@section('content')
    @auth
        {{-- Contenido para logueados --}}
        @include('errors.content.404')
    @else
        {{-- Contenido para invitados --}}
        @include('errors.content.404public')
    @endauth
@endsection