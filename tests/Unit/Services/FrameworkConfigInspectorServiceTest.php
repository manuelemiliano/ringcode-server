<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\FrameworkConfigInspectorService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FrameworkConfigInspectorServiceTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir().'/framedev_inspector_test_'.uniqid('', true);
        File::makeDirectory($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if ($this->tmpDir !== '' && File::isDirectory($this->tmpDir)) {
            File::deleteDirectory($this->tmpDir);
        }
        parent::tearDown();
    }

    #[Test]
    public function inspector_detecta_configuraciones_validas_y_nunca_expone_secretos(): void
    {
        $projectDir = $this->tmpDir.'/project';
        $nginxDir = $this->tmpDir.'/nginx';
        $supDir = $this->tmpDir.'/supervisor';
        $minioVol = $this->tmpDir.'/minio_data';
        $minioEnv = $this->tmpDir.'/minio.env';
        $mcBin = $this->tmpDir.'/mc';
        $mongodConf = $this->tmpDir.'/mongod.conf';
        $mariadbConf = $this->tmpDir.'/50-server.cnf';

        File::makeDirectory($projectDir.'/public', 0755, true);
        File::makeDirectory($projectDir.'/storage/logs', 0775, true);
        File::makeDirectory($projectDir.'/bootstrap/cache', 0775, true);
        File::makeDirectory($nginxDir.'/sites-available', 0755, true);
        File::makeDirectory($nginxDir.'/sites-enabled', 0755, true);
        File::makeDirectory($supDir, 0755, true);
        File::makeDirectory($minioVol, 0750, true);

        $realProject = (string) realpath($projectDir);

        File::put($projectDir.'/.env', implode("\n", [
            'APP_URL=https://erp.ejemplo.test',
            'DB_PORT=3306',
            'DB_MONGO_PORT=27017',
            'REDIS_HOST=127.0.0.1',
            'REDIS_PORT=6379',
            'REVERB_HOST="erp.ejemplo.test"',
            'REVERB_PORT=8080 # comentario inline',
            'VITE_REVERB_HOST="erp.ejemplo.test"',
            'FILESYSTEM_DISK=s3',
            'AWS_ACCESS_KEY_ID=minioadmin',
            'AWS_SECRET_ACCESS_KEY=SUPER_SECRET_PASSWORD_123',
            'AWS_BUCKET=framedev-bucket',
            'AWS_ENDPOINT=http://erp.ejemplo.test:9000',
            'AWS_URL=http://erp.ejemplo.test:9000/framedev-bucket',
            'AWS_USE_PATH_STYLE_ENDPOINT=true',
        ]));
        chmod($projectDir.'/.env', 0640);

        $phpVer = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $sockPath = "/run/php/php{$phpVer}-fpm.sock";

        $vhost = <<<NGINX
server {
    listen 80;
    server_name erp.ejemplo.test;
    root {$realProject}/public;
    client_max_body_size 16M;

    location ~ ^/(app|apps)/ {
        proxy_pass http://127.0.0.1:8080;
    }

    location ~ \\.php$ {
        fastcgi_pass unix:{$sockPath};
    }
}
NGINX;
        File::put($nginxDir.'/sites-available/framedev', $vhost);
        symlink($nginxDir.'/sites-available/framedev', $nginxDir.'/sites-enabled/framedev');

        $phpIni = $this->tmpDir.'/php.ini';
        File::put($phpIni, "[PHP]\nupload_max_filesize = 10M\npost_max_size = 12M\n");

        File::put($supDir.'/horizon.conf', implode("\n", [
            '[program:horizon]',
            "command=php {$realProject}/artisan horizon",
            'autostart=true',
            'autorestart=true',
            'user=manuelaguado',
            "stdout_logfile={$realProject}/storage/logs/horizon.log",
        ]));
        File::put($supDir.'/reverb.conf', implode("\n", [
            '[program:reverb]',
            "command=php {$realProject}/artisan reverb:start",
            'autostart=true',
            'autorestart=true',
            'user=manuelaguado',
            "stdout_logfile={$realProject}/storage/logs/reverb.log",
        ]));

        File::put($minioEnv, implode("\n", [
            "MINIO_VOLUMES=\"{$minioVol}\"",
            'MINIO_OPTS="--address :9000 --console-address :9001"',
            'MINIO_ROOT_USER=minioadmin',
            'MINIO_ROOT_PASSWORD=SUPER_SECRET_PASSWORD_123',
            'MINIO_SERVER_URL="http://erp.ejemplo.test:9000"',
        ]));

        File::put($mcBin, "#!/bin/sh\necho mc\n");
        chmod($mcBin, 0755);

        File::put($mongodConf, "storage:\n  dbPath: {$this->tmpDir}\nnet:\n  port: 27017\n");
        File::put($mariadbConf, "[mysqld]\nport = 3306\nbind-address = 127.0.0.1\n");

        $service = new FrameworkConfigInspectorService();
        $result = $service->runPythonInspector([
            '--project-path', $realProject,
            '--php-fpm-ini', $phpIni,
            '--nginx-dir', $nginxDir,
            '--supervisor-dir', $supDir,
            '--minio-env', $minioEnv,
            '--mc-path', $mcBin,
            '--mongod-conf', $mongodConf,
            '--mariadb-conf', $mariadbConf,
            '--skip-systemd',
            '--skip-proc',
        ]);

        $this->assertTrue($result['available']);
        $this->assertSame('erp.ejemplo.test', $result['context']['app_host']);
        $this->assertSame(0, $result['summary']['error']);
        $this->assertCount(4, $result['sections']);

        $byId = collect($result['sections'])->keyBy('id');
        $nginxBodyCheck = collect($byId['nginx']['checks'])->firstWhere('label', 'Límite de carga (client_max_body_size)');
        $this->assertIsArray($nginxBodyCheck);
        $this->assertSame('ok', $nginxBodyCheck['status']);
        $this->assertStringContainsString('16M', $nginxBodyCheck['actual']);

        $phpLimitsCheck = collect($byId['runtime_services']['checks'])->firstWhere('label', "Límites de carga PHP ({$phpVer}-FPM)");
        $this->assertIsArray($phpLimitsCheck);
        $this->assertSame('ok', $phpLimitsCheck['status']);
        $this->assertStringContainsString('upload_max_filesize = 10M', $phpLimitsCheck['actual']);
        $this->assertStringContainsString('post_max_size = 12M', $phpLimitsCheck['actual']);

        // Garantiza que ninguna contraseña aparezca en la salida JSON
        $serialized = json_encode($result, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('SUPER_SECRET_PASSWORD_123', $serialized);
    }

    #[Test]
    public function inspector_reporta_errores_cuando_rutas_y_dominio_no_coinciden(): void
    {
        $projectDir = $this->tmpDir.'/project_bad';
        $nginxDir = $this->tmpDir.'/nginx_bad';
        $supDir = $this->tmpDir.'/supervisor_bad';
        $minioEnv = $this->tmpDir.'/minio_bad.env';

        File::makeDirectory($projectDir.'/public', 0755, true);
        File::makeDirectory($projectDir.'/storage/logs', 0775, true);
        File::makeDirectory($projectDir.'/bootstrap/cache', 0775, true);
        File::makeDirectory($nginxDir.'/sites-available', 0755, true);
        File::makeDirectory($nginxDir.'/sites-enabled', 0755, true);
        File::makeDirectory($supDir, 0755, true);

        File::put($projectDir.'/.env', implode("\n", [
            'APP_URL=http://nuevo-dominio.local',
            'FILESYSTEM_DISK=s3',
            'AWS_BUCKET=framedev-bucket',
            'AWS_ENDPOINT=http://10.0.0.5:9000',
            'AWS_URL=http://10.0.0.5:9000/framedev-bucket',
            'AWS_USE_PATH_STYLE_ENDPOINT=true',
        ]));
        chmod($projectDir.'/.env', 0640);

        File::put($nginxDir.'/sites-available/framedev', "server {\n server_name otro-host.local;\n root /var/www/framedev12/public;\n}\n");
        symlink($nginxDir.'/sites-available/framedev', $nginxDir.'/sites-enabled/framedev');

        File::put($supDir.'/horizon.conf', "[program:horizon]\ncommand=php /var/www/framedev12/artisan horizon\nautostart=true\nautorestart=true\nstdout_logfile=/var/www/framedev12/storage/logs/horizon.log\n");
        File::put($minioEnv, "MINIO_VOLUMES=\"/ruta/inexistente/minio\"\nMINIO_OPTS=\"--address :9000 --console-address :9001\"\nMINIO_SERVER_URL=\"http://192.168.1.99:9000\"\n");

        $service = new FrameworkConfigInspectorService();
        $result = $service->runPythonInspector([
            '--project-path', (string) realpath($projectDir),
            '--nginx-dir', $nginxDir,
            '--supervisor-dir', $supDir,
            '--minio-env', $minioEnv,
            '--mc-path', $this->tmpDir.'/no_mc',
            '--mongod-conf', $this->tmpDir.'/no_mongod.conf',
            '--mariadb-conf', $this->tmpDir.'/no_mariadb.cnf',
            '--skip-systemd',
            '--skip-proc',
        ]);

        $this->assertTrue($result['available']);
        $this->assertSame('error', $result['summary']['status']);
        $this->assertGreaterThanOrEqual(4, $result['summary']['error']);

        $byId = collect($result['sections'])->keyBy('id');
        $this->assertSame('error', $byId['nginx']['status']);
        $this->assertSame('error', $byId['supervisor']['status']);
        $this->assertSame('error', $byId['minio']['status']);
    }

    #[Test]
    public function inspect_usa_cache_y_permite_limpiarlo(): void
    {
        Cache::forget(FrameworkConfigInspectorService::CACHE_KEY);

        $service = new FrameworkConfigInspectorService();
        $first = $service->inspect();

        $this->assertTrue($first['available']);
        $this->assertTrue(Cache::has(FrameworkConfigInspectorService::CACHE_KEY));

        $service->forgetCache();
        $this->assertFalse(Cache::has(FrameworkConfigInspectorService::CACHE_KEY));
    }
}
