<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usuarios')) {
            $hasUuid = Schema::hasColumn('usuarios', 'uuid');
            $hasSsoManaged = Schema::hasColumn('usuarios', 'sso_managed');

            if (! $hasUuid || ! $hasSsoManaged) {
                Schema::table('usuarios', function (Blueprint $table) use ($hasUuid, $hasSsoManaged): void {
                    if (! $hasUuid) {
                        $table->uuid('uuid')->nullable()->unique()->after('id');
                    }

                    if (! $hasSsoManaged) {
                        $table->boolean('sso_managed')->default(false)->after('uuid');
                    }
                });
            }

            if (Schema::hasColumn('usuarios', 'uuid')) {
                DB::table('usuarios')
                    ->whereNull('uuid')
                    ->orWhere('uuid', '')
                    ->select('id')
                    ->orderBy('id')
                    ->chunkById(200, function ($rows): void {
                        foreach ($rows as $row) {
                            DB::table('usuarios')
                                ->where('id', $row->id)
                                ->update(['uuid' => (string) Str::uuid()]);
                        }
                    });
            }
        }

        if (Schema::hasTable('role_user') && ! Schema::hasColumn('role_user', 'sso_managed')) {
            Schema::table('role_user', function (Blueprint $table): void {
                $table->boolean('sso_managed')->default(false)->after('role_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('role_user') && Schema::hasColumn('role_user', 'sso_managed')) {
            Schema::table('role_user', function (Blueprint $table): void {
                $table->dropColumn('sso_managed');
            });
        }

        if (Schema::hasTable('usuarios')) {
            $columns = array_values(array_filter(
                ['uuid', 'sso_managed'],
                static fn (string $column): bool => Schema::hasColumn('usuarios', $column),
            ));

            if ($columns !== []) {
                Schema::table('usuarios', function (Blueprint $table) use ($columns): void {
                    if (in_array('uuid', $columns, true)) {
                        $table->dropUnique(['uuid']);
                    }
                    $table->dropColumn($columns);
                });
            }
        }
    }
};
