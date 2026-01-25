<?php

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Storage;

if (!function_exists('public_storage_url')) {
    /**
     * Genera URL pública permanente
     */
    function public_storage_url(string $path, string $disk = 's3_public'): string
    {
        $publicUrl = config('filesystems.disks.' . $disk . '.url');
        $publicUrl = rtrim($publicUrl, '/');
        $path = ltrim($path, '/');
        
        return $publicUrl . '/' . $path;
    }
}

if (!function_exists('public_storage_temporary_url')) {
    /**
     * Genera URL temporal firmada con endpoint público
     */
    function public_storage_temporary_url(
        string $path, 
        \DateTimeInterface $expiration, 
        array $options = [],
        string $disk = 's3_public'
    ): string {
        $config = config('filesystems.disks.' . $disk);
        
        // Crear cliente S3
        $client = new S3Client([
            'version' => 'latest',
            'region' => $config['region'],
            'endpoint' => $config['endpoint'],
            'use_path_style_endpoint' => true,
            'credentials' => [
                'key' => $config['key'],
                'secret' => $config['secret'],
            ],
        ]);
        
        // Crear comando
        $command = $client->getCommand('GetObject', array_merge([
            'Bucket' => $config['bucket'],
            'Key' => $path,
        ], $options));
        
        // Generar URL firmada
        $request = $client->createPresignedRequest($command, $expiration);
        $presignedUrl = (string) $request->getUri();
        
        // Reemplazar endpoint interno por público
        $internalBase = rtrim($config['endpoint'], '/') . '/' . $config['bucket'];
        $publicBase = rtrim($config['url'], '/');
        
        return str_replace($internalBase, $publicBase, $presignedUrl);
    }
}