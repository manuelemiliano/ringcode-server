@extends('layouts.backend.base')
@section('content')
    @include('pages.network.usertable.content.tablevisitors')
@endsection
<x-backend.navigation-menu :active="$currentRoute">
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
