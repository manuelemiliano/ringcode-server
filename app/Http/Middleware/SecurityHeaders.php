<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // 2. Limpieza de URL (Corrección Nivel 9)
        // config() devuelve mixed. Validamos que sea string antes de parsear.
        $rawUrl = config('filesystems.disks.s3.url');
        $minioOrigin = '';

        if (is_string($rawUrl) && !empty($rawUrl)) {
            // Extraemos componentes de forma segura
            $scheme = parse_url($rawUrl, PHP_URL_SCHEME);
            $host = parse_url($rawUrl, PHP_URL_HOST);
            $port = parse_url($rawUrl, PHP_URL_PORT);

            // Solo si hay host, construimos el origen
            if ($host) {
                $minioOrigin = ($scheme ?: 'http') . '://' . $host . ($port ? ':' . $port : '');
            }
        }
        
        // 1. ANTI-CLICKJACKING
        // Evita que tu sitio sea cargado dentro de un iframe en otro dominio.
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // 2. ANTI-MIME SNIFFING
        // Obliga al navegador a respetar el tipo de archivo declarado.
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // 3. REFERRER POLICY
        // Controla cuánta información se envía al hacer clic en un enlace externo.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // 4. HSTS (HTTP Strict Transport Security)
        // Fuerza el uso de HTTPS. Puede desactivarse con SECURITY_HSTS_ENABLED=false
        // cuando se usa un certificado autofirmado en red local.
        if (config('app.hsts_enabled', true) && ($request->isSecure() || app()->environment('production'))) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        // 5. CONTENT SECURITY POLICY (CSP) - EL ESCUDO PRINCIPAL
        // Define desde dónde se pueden cargar scripts, estilos y fuentes.
        // Hemos incluido 'unsafe-inline' porque Metronic y Livewire/Alpine suelen requerirlo.

        $csp = "default-src 'self'; ".
               "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://unpkg.com; ". // EasyMDE (unpkg)
               "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://unpkg.com; ". // Google Fonts
               "font-src 'self' https://fonts.gstatic.com data:; ". // Iconos y Fuentes
               "img-src 'self' data: http: https: " . $minioOrigin . "; ". // Imágenes
               "object-src 'self' " . $minioOrigin . "; " . 
               "frame-src 'self' " . $minioOrigin . "; " .    
               "connect-src 'self' ws: wss: http: https:;"; // WebSockets (Reverb) y APIs

        // Limpiamos los saltos de línea para que sea un header válido
        $response->headers->set('Content-Security-Policy', preg_replace('/\s+/', ' ', trim($csp)));

        // 6. PERMISSIONS POLICY
        // En el módulo web público de visitantes (/q/*) Chrome requiere acceso a
        // cámara, micrófono y geolocalización para capturar foto, validar geovalla y negociar WebRTC.
        if ($request->is('q/*')) {
            $response->headers->set('Permissions-Policy', 'geolocation=(self), microphone=(self), camera=(self)');
        } else {
            $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
        }

        return $response;
    }
}