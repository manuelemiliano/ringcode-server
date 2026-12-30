<!--begin::Javascript-->
<!--begin::Global Javascript Bundle-->
<script src="{{ asset('assets/js/core.bundle.js') }}">
</script>
<script src="{{ asset('assets/vendors/ktui/ktui.min.js') }}">
</script>
<script src="{{ asset('assets/vendors/apexcharts/apexcharts.min.js') }}">
</script>
<script src="{{ asset('assets/js/widgets/general.js') }}">
</script>
<script src="{{ asset('assets/js/sweetalert2@11.js') }}">
</script>
<script src="{{ asset('assets/js/adaptive-tables.js') }}?v=2">
</script>

<!--end::Global Javascript Bundle-->
<!--begin::Custom Javascript-->
@stack('custom_js')
<!--end::Custom Javascript-->
<!--begin::Page Vendors Javascript-->
@stack('vendor_js')
<!--end::Page Vendors Javascript-->
<!--begin::Page Custom Javascript-->
@stack('page_js')
<!--end::Page Custom Javascript-->
<!--begin::Compiled App Scripts-->
@vite(['resources/js/app.js'])
<!--end::Compiled App Scripts-->
<!--end::Javascript-->
