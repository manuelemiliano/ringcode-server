@extends('layouts.demo1.base')
@section('content')
    @include('pages.demo1.content')
@endsection
<x-demo1.navigation-menu>
</x-demo1.navigation-menu>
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
