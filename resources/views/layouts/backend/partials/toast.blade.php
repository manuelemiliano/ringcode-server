<!--
// Un éxito simple
return redirect()->back()->with('success', 'Configuración guardada en MinIO.');

// Una advertencia
return redirect()->back()->with('warning', 'El proceso de Python tardó más de lo esperado.');

// Un error crítico
return redirect()->back()->with('error', 'No se pudo conectar con el servidor 192.168.1.153.');
-->
<script>
// Esperamos a que el DOM esté cargado
document.addEventListener('DOMContentLoaded', function () {

    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 4000,
        timerProgressBar: true,
        // Añadimos un ancho fijo para asegurar que el icono tenga espacio
        width: '350px', 
        // --- ANIMACIONES MODERNAS ---
        showClass: {
            popup: 'animate__animated animate__fadeInRight' // Entra desde la derecha
        },
        hideClass: {
            popup: 'animate__animated animate__fadeOutRight' // Sale hacia la derecha
        },
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer)
            toast.addEventListener('mouseleave', Swal.resumeTimer)
        }
    });

    // Éxito
    @if (session('status') || session('success'))
        Toast.fire({
            icon: 'success',
            title: "{{ session('status') ?? session('success') }}"
        });
    @endif

    // Error
    @if (session('error'))
        Toast.fire({
            icon: 'error',
            title: "{{ session('error') }}"
        });
    @endif

    // Advertencia
    @if (session('warning'))
        Toast.fire({
            icon: 'warning',
            title: "{{ session('warning') }}"
        });
    @endif

    // Validación (Lista de errores)
    @if ($errors->any())
        Toast.fire({
            icon: 'error',
            title: 'Errores de validación',
            html: '<div style="text-align: left; font-size: 0.85em; margin-top: 5px;">' +
                  '@foreach ($errors->all() as $error) <span>• {{ $error }}</span><br> @endforeach' +
                  '</div>'
        });
    @endif

});
</script>