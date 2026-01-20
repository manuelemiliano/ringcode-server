<?php

namespace App\Http\Controllers\Api\Soap;

use App\Http\Controllers\Controller;
use App\Services\External\CatalogoService;
use Laminas\Soap\AutoDiscover;
use Laminas\Soap\Server;
use Illuminate\Http\Request;

class CatalogoSoapController extends Controller
{
/**
     * Genera el archivo WSDL dinámicamente.
     * URL: GET /api/soap/catalogos?wsdl
     * @return void
     */
    public function wsdl()
    {
        // Configuramos AutoDiscover para leer nuestra clase de Servicio
        $autodiscover = new AutoDiscover();
        $autodiscover->setClass(CatalogoService::class);
        $autodiscover->setUri(route('api.soap.endpoint')); // A dónde se mandan los datos
        
        // Renderizar XML
        header('Content-Type: application/xml');
        echo $autodiscover->generate()->toXml();
        exit;
    }

/**
     * Procesa las peticiones SOAP reales (POST).
     * @return void
     */
    public function handle()
    {
        // URL del WSDL para validar el esquema
        $wsdl = route('api.soap.wsdl');

        // Iniciamos el Servidor SOAP
        $server = new Server($wsdl, [
            'cache_wsdl' => WSDL_CACHE_NONE, // Desactivar caché en desarrollo
        ]);

        // Le decimos qué clase ejecuta la lógica (La misma que usa REST)
        $server->setClass(CatalogoService::class);
        
        // Ejecutar
        $server->handle();
        exit;
    }
}