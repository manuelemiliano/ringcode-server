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
        if (Schema::hasTable('dependencias')) {
            $hasUuid = Schema::hasColumn('dependencias', 'uuid');
            $hasSsoManaged = Schema::hasColumn('dependencias', 'sso_managed');

            if (! $hasUuid || ! $hasSsoManaged) {
                Schema::table('dependencias', function (Blueprint $table) use ($hasUuid, $hasSsoManaged): void {
                    if (! $hasUuid) {
                        $table->uuid('uuid')->nullable()->after('id')->unique('org_dependencias_uuid_unique');
                    }

                    if (! $hasSsoManaged) {
                        $table->boolean('sso_managed')->default(false)->after('uuid');
                    }
                });
            }
        }

        if (Schema::hasTable('puestos_cargos')) {
            $hasUuid = Schema::hasColumn('puestos_cargos', 'uuid');
            $hasSsoManaged = Schema::hasColumn('puestos_cargos', 'sso_managed');

            if (! $hasUuid || ! $hasSsoManaged) {
                Schema::table('puestos_cargos', function (Blueprint $table) use ($hasUuid, $hasSsoManaged): void {
                    if (! $hasUuid) {
                        $table->uuid('uuid')->nullable()->after('id')->unique('org_puestos_cargos_uuid_unique');
                    }

                    if (! $hasSsoManaged) {
                        $table->boolean('sso_managed')->default(false)->after('uuid');
                    }
                });
            }
        }

        if (Schema::hasTable('areas')) {
            $hasUuid = Schema::hasColumn('areas', 'uuid');
            $hasSsoManaged = Schema::hasColumn('areas', 'sso_managed');
            $hasAreaSucesora = Schema::hasColumn('areas', 'area_sucesora_id');

            if (! $hasUuid || ! $hasSsoManaged || ! $hasAreaSucesora) {
                Schema::table('areas', function (Blueprint $table) use ($hasUuid, $hasSsoManaged, $hasAreaSucesora): void {
                    if (! $hasUuid) {
                        $table->uuid('uuid')->nullable()->after('id')->unique('org_areas_uuid_unique');
                    }

                    if (! $hasSsoManaged) {
                        $table->boolean('sso_managed')->default(false)->after('uuid');
                    }

                    if (! $hasAreaSucesora) {
                        $table->unsignedBigInteger('area_sucesora_id')->nullable()->after('area_padre_id');
                        $table->foreign('area_sucesora_id', 'org_areas_sucesora_fk')->references('id')->on('areas')->nullOnDelete();
                    }
                });
            }
        }

        if (Schema::hasTable('organigrama_versiones')) {
            $hasUuid = Schema::hasColumn('organigrama_versiones', 'uuid');
            $hasDependenciaId = Schema::hasColumn('organigrama_versiones', 'dependencia_id');
            $hasSsoManaged = Schema::hasColumn('organigrama_versiones', 'sso_managed');
            $hasSsoSyncHash = Schema::hasColumn('organigrama_versiones', 'sso_sync_hash');

            if (! $hasUuid || ! $hasDependenciaId || ! $hasSsoManaged || ! $hasSsoSyncHash) {
                Schema::table('organigrama_versiones', function (Blueprint $table) use (
                    $hasUuid,
                    $hasDependenciaId,
                    $hasSsoManaged,
                    $hasSsoSyncHash
                ): void {
                    if (! $hasUuid) {
                        $table->uuid('uuid')->nullable()->after('id')->unique('org_versiones_uuid_unique');
                    }

                    if (! $hasDependenciaId) {
                        $table->unsignedBigInteger('dependencia_id')->nullable()->after('uuid');
                        $table->index('dependencia_id', 'org_versiones_dependencia_idx');
                        $table->foreign('dependencia_id', 'org_versiones_dependencia_fk')->references('id')->on('dependencias')->nullOnDelete();
                    }

                    if (! $hasSsoManaged) {
                        $table->boolean('sso_managed')->default(false)->after('dependencia_id');
                    }

                    if (! $hasSsoSyncHash) {
                        $table->char('sso_sync_hash', 64)->nullable()->after('hash_sha256');
                    }
                });
            }
        }

        if (Schema::hasTable('organigrama_asignaciones')) {
            $hasUuid = Schema::hasColumn('organigrama_asignaciones', 'uuid');
            $hasSsoManaged = Schema::hasColumn('organigrama_asignaciones', 'sso_managed');

            if (! $hasUuid || ! $hasSsoManaged) {
                Schema::table('organigrama_asignaciones', function (Blueprint $table) use ($hasUuid, $hasSsoManaged): void {
                    if (! $hasUuid) {
                        $table->uuid('uuid')->nullable()->after('id')->unique('org_asignaciones_uuid_unique');
                    }

                    if (! $hasSsoManaged) {
                        $table->boolean('sso_managed')->default(false)->after('uuid');
                    }
                });
            }
        }

        $tablesToBackfill = [
            'dependencias',
            'puestos_cargos',
            'areas',
            'organigrama_versiones',
            'organigrama_asignaciones',
        ];

        foreach ($tablesToBackfill as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'uuid')) {
                continue;
            }

            DB::table($tableName)
                ->whereNull('uuid')
                ->orWhere('uuid', '')
                ->select('id')
                ->orderBy('id')
                ->chunkById(200, static function ($rows) use ($tableName): void {
                    foreach ($rows as $row) {
                        DB::table($tableName)
                            ->where('id', $row->id)
                            ->update(['uuid' => (string) Str::uuid()]);
                    }
                });
        }
    }

    public function down(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        if (Schema::hasTable('organigrama_asignaciones')) {
            $hasUuid = Schema::hasColumn('organigrama_asignaciones', 'uuid');
            $columns = array_values(array_filter(
                ['uuid', 'sso_managed'],
                static fn (string $column): bool => Schema::hasColumn('organigrama_asignaciones', $column),
            ));

            if ($hasUuid) {
                Schema::table('organigrama_asignaciones', function (Blueprint $table): void {
                    $table->dropUnique('org_asignaciones_uuid_unique');
                });
            }

            if ($columns !== []) {
                Schema::table('organigrama_asignaciones', function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable('organigrama_versiones')) {
            $hasUuid = Schema::hasColumn('organigrama_versiones', 'uuid');
            $hasDependenciaId = Schema::hasColumn('organigrama_versiones', 'dependencia_id');
            $columns = array_values(array_filter(
                ['uuid', 'dependencia_id', 'sso_managed', 'sso_sync_hash'],
                static fn (string $column): bool => Schema::hasColumn('organigrama_versiones', $column),
            ));

            if ($hasDependenciaId) {
                Schema::table('organigrama_versiones', function (Blueprint $table) use ($isSqlite): void {
                    if ($isSqlite) {
                        $table->dropForeign(['dependencia_id']);
                    } else {
                        $table->dropForeign('org_versiones_dependencia_fk');
                    }
                    $table->dropIndex('org_versiones_dependencia_idx');
                });
            }

            if ($hasUuid) {
                Schema::table('organigrama_versiones', function (Blueprint $table): void {
                    $table->dropUnique('org_versiones_uuid_unique');
                });
            }

            if ($columns !== []) {
                Schema::table('organigrama_versiones', function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable('areas')) {
            $hasUuid = Schema::hasColumn('areas', 'uuid');
            $hasAreaSucesora = Schema::hasColumn('areas', 'area_sucesora_id');
            $columns = array_values(array_filter(
                ['uuid', 'sso_managed', 'area_sucesora_id'],
                static fn (string $column): bool => Schema::hasColumn('areas', $column),
            ));

            if ($hasAreaSucesora) {
                Schema::table('areas', function (Blueprint $table) use ($isSqlite): void {
                    if ($isSqlite) {
                        $table->dropForeign(['area_sucesora_id']);
                    } else {
                        $table->dropForeign('org_areas_sucesora_fk');
                    }
                });
            }

            if ($hasUuid) {
                Schema::table('areas', function (Blueprint $table): void {
                    $table->dropUnique('org_areas_uuid_unique');
                });
            }

            if ($columns !== []) {
                Schema::table('areas', function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable('puestos_cargos')) {
            $hasUuid = Schema::hasColumn('puestos_cargos', 'uuid');
            $columns = array_values(array_filter(
                ['uuid', 'sso_managed'],
                static fn (string $column): bool => Schema::hasColumn('puestos_cargos', $column),
            ));

            if ($hasUuid) {
                Schema::table('puestos_cargos', function (Blueprint $table): void {
                    $table->dropUnique('org_puestos_cargos_uuid_unique');
                });
            }

            if ($columns !== []) {
                Schema::table('puestos_cargos', function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable('dependencias')) {
            $hasUuid = Schema::hasColumn('dependencias', 'uuid');
            $columns = array_values(array_filter(
                ['uuid', 'sso_managed'],
                static fn (string $column): bool => Schema::hasColumn('dependencias', $column),
            ));

            if ($hasUuid) {
                Schema::table('dependencias', function (Blueprint $table): void {
                    $table->dropUnique('org_dependencias_uuid_unique');
                });
            }

            if ($columns !== []) {
                Schema::table('dependencias', function (Blueprint $table) use ($columns): void {
                    $table->dropColumn($columns);
                });
            }
        }
    }
};
