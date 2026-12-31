<?php

// routes/web.php
use Illuminate\Support\Facades\Route;

// Importando otros archivos
require __DIR__ . '/framework.php';
require __DIR__ . '/sso/client.php';

// Rutas propias de la aplicación host (sin alterar routes/framework.php)
if (file_exists(__DIR__ . '/app.php')) {
    require __DIR__ . '/app.php';
}
