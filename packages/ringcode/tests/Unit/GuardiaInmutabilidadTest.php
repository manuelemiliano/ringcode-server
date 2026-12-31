<?php

declare(strict_types=1);

namespace RingCode\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class GuardiaInmutabilidadTest extends TestCase
{
    public function test_guardia_aprueba_el_estado_actual_del_repositorio(): void
    {
        $repository = dirname(__DIR__, 4);
        $bash = $this->findBash();
        $reference = $this->findReference($repository);

        if ($bash === null || ! is_dir($repository.'/.git') || $reference === null) {
            self::markTestSkipped('La prueba requiere Bash, un repositorio Git y la referencia framework-base.');
        }

        exec(sprintf(
            'cd %s && %s %s %s local 2>&1',
            escapeshellarg($repository),
            escapeshellarg($bash),
            escapeshellarg($repository.'/packages/ringcode/scripts/guardia-inmutabilidad.sh'),
            escapeshellarg($reference),
        ), $output, $status);

        self::assertSame(0, $status, implode(PHP_EOL, $output));
    }

    private function findBash(): ?string
    {
        $candidates = [
            getenv('RINGCODE_BASH'),
            '/usr/bin/bash',
            '/bin/bash',
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function findReference(string $repository): ?string
    {
        foreach (['framework-base', 'origin/framework-base'] as $reference) {
            exec(sprintf(
                'git -C %s rev-parse --verify %s 2>&1',
                escapeshellarg($repository),
                escapeshellarg($reference),
            ), $output, $status);

            if ($status === 0) {
                return $reference;
            }
        }

        return null;
    }
}
