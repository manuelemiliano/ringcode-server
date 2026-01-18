@extends('layouts.backend.base')

@section('content')
    @include('admin.sessions.content.index')
@endsection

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

@push('custom_css')
    <style>
        /* Page-specific styles */
    </style>
@endpush

@push('page_js')
    <script>
        // Page-specific JavaScript
    </script>
@endpush

@push('scripts')
    @vite('resources/js/admin/sessions.js')
@endpush
