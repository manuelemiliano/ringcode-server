<?php

declare(strict_types=1);

namespace RingCode\Database\Seeders;

use Illuminate\Database\Seeder;

final class RingCodeSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RingCodePermissionsSeeder::class,
        ]);
    }
}
