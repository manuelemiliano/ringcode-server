<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Rest\CatalogoRestController;
use App\Http\Controllers\Api\Soap\CatalogoSoapController;

/*
|--------------------------------------------------------------------------
| RUTAS REST (JSON) - Moderno
|--------------------------------------------------------------------------
| Protegidas con Sanctum y Auditadas
*/
Route::middleware(['auth:sanctum', 'auditar:api_rest'])->group(function () {
    Route::get('/v1/catalogos/{slug}', [CatalogoRestController::class, 'index']);
});

// 2. API SOAP (XML) - Híbrida
Route::prefix('soap')->group(function () {
    
    // A. WSDL (Público)
    // El mapa del servicio debe ser público para que los clientes sepan cómo conectarse
    Route::get('/catalogos', [CatalogoSoapController::class, 'wsdl'])->name('api.soap.wsdl');
    
    // B. PROCESO (Protegido con Sanctum)
    // El endpoint POST que ejecuta la acción sí requiere token
    Route::post('/catalogos', [CatalogoSoapController::class, 'handle'])
        ->middleware(['auth:sanctum', 'auditar:api_soap']) // <--- AQUÍ LA MAGIA
        ->name('api.soap.endpoint');
});
