<?php

declare(strict_types=1);

use App\Services\Audit\AuditMongoIndexManager;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! $this->shouldRunOnMongo()) {
            return;
        }

        app(AuditMongoIndexManager::class)->ensureIndexes();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! $this->shouldRunOnMongo()) {
            return;
        }

        app(AuditMongoIndexManager::class)->dropManagedIndexes();
    }

    /**
     * Evita mutar la instancia real de MongoDB durante pruebas unitarias/feature con SQLite
     * salvo que se habilite explícitamente AUDIT_MONGO_MIGRATE_IN_TESTING=true.
     */
    private function shouldRunOnMongo(): bool
    {
        if (app()->environment('testing') && ! (bool) config('audit.mongodb.run_migrations_in_testing', false)) {
            return false;
        }

        $connectionName = app(AuditMongoIndexManager::class)->connectionName();
        $dsn = config("database.connections.{$connectionName}.dsn");
        $host = config("database.connections.{$connectionName}.host");

        return (is_string($dsn) && $dsn !== '') || (is_string($host) && $host !== '');
    }
};
