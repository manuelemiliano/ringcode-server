<?php

declare(strict_types=1);

namespace RingCode\Console\Commands;

use Illuminate\Console\Command;
use RingCode\Database\Seeders\RingCodeSeeder;

final class SeedRingCodeCommand extends Command
{
    protected $signature = 'ringcode:seed';

    protected $description = 'Sembrar permisos y rol predeterminado de RingCode';

    public function handle(): int
    {
        $this->call('db:seed', [
            '--class' => RingCodeSeeder::class,
            '--force' => true,
        ]);

        $this->info('RingCode: permisos y rol predeterminado completados.');

        return self::SUCCESS;
    }
}
