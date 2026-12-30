<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Almacenamiento distribuido de Actas del Organigrama (S3 / MinIO)
    |--------------------------------------------------------------------------
    |
    | Por defecto usa el disco 's3' para soportar arquitecturas balanceadas
    | y distribuidas. Todas las Actas PDF se almacenan con visibilidad privada
    | y verificación de integridad SHA-256.
    |
    */
    'actas_disk' => env('ORGANIGRAMA_ACTAS_DISK', 's3'),
    'actas_dir' => env('ORGANIGRAMA_ACTAS_DIR', 'organigrama/actas'),
    'nombramientos_dir' => env('ORGANIGRAMA_NOMBRAMIENTOS_DIR', 'organigrama/nombramientos'),
];
