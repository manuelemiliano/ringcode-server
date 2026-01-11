<script>
    // Esperamos a que el DOM esté cargado (compatible con Metronic)
    document.addEventListener('DOMContentLoaded', function () {
        
        // 1. ÉXITO ESTÁNDAR (session('status'))
        // Lo mapeamos a variant: 'success'
        @if (session('status'))
            KTToast.show({
                message: "{{ session('status') }}",
                variant: "success", 
            });
        @endif

        // 2. ÉXITO EXPLÍCITO (session('success'))
        @if (session('success'))
            KTToast.show({
                message: "{{ session('success') }}",
                variant: "success",
            });
        @endif

        // 3. ADVERTENCIAS (session('warning'))
        // Mapeamos a variant: 'warning'
        @if (session('warning'))
            KTToast.show({
                message: "{{ session('warning') }}",
                variant: "warning",
            });
        @endif

        // 4. ERRORES DE LÓGICA (session('error'))
        // Mapeamos a variant: 'destructive'
        @if (session('error'))
            KTToast.show({
                message: "{{ session('error') }}",
                variant: "destructive",
            });
        @endif

        // 5. INFORMACIÓN (session('info'))
        @if (session('info'))
            KTToast.show({
                message: "{{ session('info') }}",
                variant: "info",
            });
        @endif

        // 6. PERSONALIZADO (Tu requerimiento específico)
        // Si envías ->with(['mensaje' => 'Hola', 'variant' => 'primary'])
        @if (session('mensaje') && session('variant'))
            KTToast.show({
                message: "{{ session('mensaje') }}",
                variant: "{{ session('variant') }}",
            });
        @endif

        // 7. ERRORES DE VALIDACIÓN ($errors)
        // Si el formulario falla, mostramos un toast destructivo genérico
        @if ($errors->any())
            KTToast.show({
                message: "Hay errores en el formulario. Por favor revísalos.",
                variant: "destructive",
            });
        @endif

    });
</script>