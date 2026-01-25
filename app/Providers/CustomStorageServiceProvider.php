<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Storage;
use Aws\S3\S3Client;

class CustomStorageServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Storage::disk('s3_public')->buildTemporaryUrlsUsing(
            function (string $path, \DateTimeInterface $expiration, array $options) {
                $config = config('filesystems.disks.s3_public');
                
                // Crear cliente S3 con endpoint interno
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
                
                // Crear comando GetObject
                $command = $client->getCommand('GetObject', array_merge([
                    'Bucket' => $config['bucket'],
                    'Key' => $path,
                ], $options));
                
                // Generar URL pre-firmada
                $request = $client->createPresignedRequest($command, $expiration);
                $presignedUrl = (string) $request->getUri();
                
                // Reemplazar endpoint interno por URL pública
                $internalEndpoint = rtrim($config['endpoint'], '/');
                $publicUrl = rtrim($config['url'], '/');
                
                return str_replace(
                    $internalEndpoint . '/' . $config['bucket'],
                    $publicUrl,
                    $presignedUrl
                );
            }
        );
    }
}