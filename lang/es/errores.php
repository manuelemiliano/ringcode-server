<?php

/*
|--------------------------------------------------------------------------
| GUÍA RÁPIDA DE IMPLEMENTACIÓN DE IDIOMAS
|--------------------------------------------------------------------------
|
| SINTAXIS: nombre_archivo.clave.subclave
|
| 1. EN VISTAS (BLADE):
|    -----------------------------------------------------
|    Imprimir texto:
|    <h1>{{ __('errores.http.404.titulo') }}</h1>
|
|    Dentro de atributos HTML:
|    <input placeholder="{{ __('errores.general.nombre') }}">
|
| 2. EN CONTROLADORES / PHP:
|    -----------------------------------------------------
|    Flash Message:
|    return back()->with('error', __('errores.general.fallo_guardar'));
|
|    Lanzar Excepción:
|    abort(403, __('errores.http.403.mensaje'));
|
| 3. CON VARIABLES (PARÁMETROS):
|    -----------------------------------------------------
|    Definición en este archivo:
|    'bienvenida' => 'Hola :nombre, acceso concedido.',
|
|    Implementación:
|    __('errores.bienvenida', ['nombre' => 'Manuel'])
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Mensajes de Error Personalizados
    |--------------------------------------------------------------------------
    */

    // Errores HTTP comunes (para tus vistas en resources/views/errors/)
    'http' => [
        '401' => [
            'titulo' => 'No autenticado',
            'mensaje' => 'Debes iniciar sesión para acceder a este recurso.',
        ],
        '403' => [
            'titulo' => 'Acceso denegado',
            'mensaje' => 'No tienes permisos para realizar esta acción.',
        ],
        '404' => [
            'titulo' => 'Página no encontrada',
            'mensaje' => 'Lo sentimos, la página que buscas no existe o ha sido movida.',
        ],
        '419' => [
            'titulo' => 'Página expirada',
            'mensaje' => 'Tu sesión ha expirado. Por favor, recarga la página e intenta nuevamente.',
        ],
        '500' => [
            'titulo' => 'Error del servidor',
            'mensaje' => 'Ocurrió un error interno en nuestros servidores.',
        ],
        '503' => [
            'titulo' => 'Servicio no disponible',
            'mensaje' => 'Estamos realizando tareas de mantenimiento. Volveremos pronto.',
        ],
    ],

    // Errores genéricos de lógica de negocio
    'general' => [
        'error_inesperado' => 'Ha ocurrido un error inesperado. Por favor contacta al administrador.',
        'fallo_guardar' => 'No se pudo guardar la información. Intenta nuevamente.',
        'fallo_eliminar' => 'No se pudo eliminar el registro.',
        'registro_no_encontrado' => 'El registro solicitado no existe en la base de datos.',
        'accion_no_permitida' => 'Esta acción no está permitida en el estado actual del registro.',
    ],

];