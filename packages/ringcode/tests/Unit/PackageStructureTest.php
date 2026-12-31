<?php

declare(strict_types=1);

namespace RingCode\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class PackageStructureTest extends TestCase
{
    public function test_package_foundation_files_exist(): void
    {
        $root = dirname(__DIR__, 2);

        self::assertFileExists($root.'/composer.json');
        self::assertFileExists($root.'/src/RingCodeServiceProvider.php');
        self::assertFileExists($root.'/config/ringcode.php');
        self::assertFileExists($root.'/routes/api.php');
        self::assertFileExists($root.'/routes/web.php');
        self::assertFileExists($root.'/routes/channels.php');
        self::assertFileExists($root.'/scripts/guardia-inmutabilidad.sh');
    }

    public function test_package_identity_is_ringcode(): void
    {
        $composerJson = file_get_contents(dirname(__DIR__, 2).'/composer.json');
        self::assertIsString($composerJson);

        /** @var array{
         *     name: string,
         *     autoload: array{psr-4: array<string, string>},
         *     extra: array{laravel: array{providers: list<string>}}
         * } $composer
         */
        $composer = json_decode(
            $composerJson,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertSame('ringcode/core', $composer['name']);
        self::assertArrayHasKey('RingCode\\', $composer['autoload']['psr-4']);
        self::assertContains(
            'RingCode\\RingCodeServiceProvider',
            $composer['extra']['laravel']['providers'],
        );
    }
}
