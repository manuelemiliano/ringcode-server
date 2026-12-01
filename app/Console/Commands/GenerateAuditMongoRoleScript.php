<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateAuditMongoRoleScript extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'audit:mongo-role-script
                            {--app-user=manuti_audit_app : Usuario MongoDB de solo inserción/lectura para la aplicación}
                            {--prune-user=manuti_audit_pruner : Usuario MongoDB exclusivo para purga programada (privacy:prune-logs)}';

    /**
     * The console command description.
     */
    protected $description = 'Genera el script mongosh para configurar roles RBAC de mínimo privilegio (insert/find) en MongoDB.';

    public function handle(): int
    {
        $rawDb = config('database.connections.mongodb.database', 'auditoria_db');
        $database = is_string($rawDb) && $rawDb !== '' ? $rawDb : 'auditoria_db';

        $rawCol = config('audit.mongodb.collection', 'audit_logs');
        $collection = is_string($rawCol) && $rawCol !== '' ? $rawCol : 'audit_logs';

        $rawAppUser = $this->option('app-user');
        $appUser = is_string($rawAppUser) && trim($rawAppUser) !== '' ? trim($rawAppUser) : 'manuti_audit_app';

        $rawPruneUser = $this->option('prune-user');
        $pruneUser = is_string($rawPruneUser) && trim($rawPruneUser) !== '' ? trim($rawPruneUser) : 'manuti_audit_pruner';

        $script = <<<JS
// ============================================================================
// Mañuti Framework — MongoDB 7.0 RBAC de Mínimo Privilegio (ISO/IEC 27001)
// Base de datos: {$database} | Colección: {$collection}
// ============================================================================
use {$database};

// 1. Rol de aplicación: SOLO insert y find (sin update ni remove)
db.createRole({
  role: "manutiAuditAppendOnly",
  privileges: [
    {
      resource: { db: "{$database}", collection: "{$collection}" },
      actions: ["insert", "find"]
    },
    {
      resource: { db: "{$database}", collection: "system_errors" },
      actions: ["insert", "find"]
    }
  ],
  roles: []
});

// 2. Usuario operativo para Laravel / Horizon (configurar en DB_MONGO_USERNAME)
db.createUser({
  user: "{$appUser}",
  pwd: passwordPrompt(),
  roles: [{ role: "manutiAuditAppendOnly", db: "{$database}" }]
});

// 3. Rol dedicado para mantenimiento/purga (privacy:prune-logs)
db.createRole({
  role: "manutiAuditPruner",
  privileges: [
    {
      resource: { db: "{$database}", collection: "{$collection}" },
      actions: ["find", "remove"]
    }
  ],
  roles: []
});

// 4. Usuario exclusivo de purga (configurar en DB_MONGO_PRUNE_USERNAME)
db.createUser({
  user: "{$pruneUser}",
  pwd: passwordPrompt(),
  roles: [{ role: "manutiAuditPruner", db: "{$database}" }]
});
JS;

        foreach (explode("\n", $script) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
