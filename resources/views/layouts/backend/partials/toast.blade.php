<script>
// Esperamos a que el DOM esté cargado
document.addEventListener('DOMContentLoaded', function () {

    // Configuración base para reutilizar en todos los toasts
    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 4000,
        timerProgressBar: true,
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer)
            toast.addEventListener('mouseleave', Swal.resumeTimer)
        }
    });

    // 1. ÉXITO (status o success)
    @if (session('status') || session('success'))
        Toast.fire({
            icon: 'success',
            title: "{{ session('status') ?? session('success') }}"
        });
    @endif

    // 2. ADVERTENCIAS (warning)
    @if (session('warning'))
        Toast.fire({
            icon: 'warning',
            title: "{{ session('warning') }}"
        });
    @endif

    // 3. ERRORES DE LÓGICA (error)
    @if (session('error'))
        Toast.fire({
            icon: 'error',
            title: "{{ session('error') }}"
        });
    @endif

    // 4. INFORMACIÓN (info)
    @if (session('info'))
        Toast.fire({
            icon: 'info',
            title: "{{ session('info') }}"
        });
    @endif

    // 5. PERSONALIZADO (Mensaje + Variante dinámica)
    @if (session('mensaje') && session('variant'))
        Toast.fire({
            icon: "{{ session('variant') === 'destructive' ? 'error' : (session('variant') === 'primary' ? 'info' : session('variant')) }}",
            title: "{{ session('mensaje') }}"
        });
    @endif

    // 6. ERRORES DE VALIDACIÓN ($errors)
    @if ($errors->any())
        @php
            $errorList = "<ul>";
            foreach ($errors->all() as $error) {
                $errorList .= "<li>• $error</li>";
            }
            $errorList .= "</ul>";
        @endphp

        Swal.fire({
            title: 'Errores de validación',
            html: '{!! $errorList !!}',
            icon: 'error',
            confirmButtonText: 'Entendido',
            confirmButtonColor: '#3085d6',
        });
    @endif

});
</script>