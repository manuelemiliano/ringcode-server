@extends('layouts.backend.base')
@section('content')
    @include('pages.dashboards.content')
@endsection
<x-backend.navigation-menu>
</x-backend.navigation-menu>
<x-shared.theme-mode>
</x-shared.theme-mode>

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
