<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Usuario;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Jobs\ProcessAuditLog;

class AnonymizeUser extends Command
{
    /**
     * Summary of signature
     * @var string
     */
    protected $signature = 'privacy:anonymize {user_id : El ID del usuario a anonimizar}';
    protected $description = 'Sobrescribe los datos personales de un usuario para cumplir con el Derecho al Olvido (GDPR/ISO).';

    public function handle()
    {
        $id = $this->argument('user_id');
        $user = Usuario::find($id);

        if (!$user) {
            $this->error("Usuario ID $id no encontrado.");
            return 1;
        }

        if ($this->confirm("¿Estás seguro de ANONIMIZAR al usuario {$user->usuario} ({$user->nombres})? Esta acción es IRREVERSIBLE.")) {

            DB::transaction(function () use ($user) {
                // 1. Generar datos anónimos
                $anonString = 'ANONIMO_' . $user->id . '_' . Str::random(6);

                // 2. Sobrescribir PII (Datos Personales)
                $user->nombres = 'Usuario';
                $user->apellido_paterno = 'Eliminado';
                $user->apellido_materno = null;
                $user->usuario = 'deleted_' . $user->id; // Mantenemos único el username
                $user->correo = $anonString . '@system.local'; // Correo falso único
                $user->password = bcrypt(Str::random(32)); // Inutilizar acceso
                $user->remember_token = null;
                
                // 3. Estatus: Suspendido/Eliminado
                // Buscamos el ID del estatus SUSPENDIDO o ELIMINADO en tu catálogo
                $catSuspendido = \App\Models\Catalogo::where('catalogo', 'USR_SUSPENDIDO')->value('id');
                if ($catSuspendido) {
                    $user->cat_status = $catSuspendido;
                }

                // 4. Limpiar Perfil Extendido (EAV)
                // Borramos teléfonos, direcciones, avatares...
                $user->configuraciones()->delete();

                // 5. Invalidar sesiones activas
                \App\Models\Login::where('usuario_id', $user->id)->update(['open' => false]);

                $user->save();
                
                // Opcional: Soft Delete final
                $user->delete();
            });

            // Auditoría de la acción
            ProcessAuditLog::dispatch([
                'usuario_id'     => null, // Sistema
                'usuario_nombre' => 'SYSTEM (Console)',
                'permiso'        => 'privacy.right_to_erasure',
                'url'            => 'CLI',
                'metodo'         => 'COMMAND',
                'ip'             => '127.0.0.1',
                'user_agent'     => 'Artisan',
                'status'         => 200,
                'payload'        => ['target_id' => $id, 'action' => 'Anonymized PII'],
                'created_at'     => now(),
            ]);

            $this->info("Usuario $id ha sido anonimizado correctamente.");
        }

        return 0;
    }
}

/* 
Cuando recibas una solicitud legal ARCO (Acceso, Rectificación, Cancelación, Oposición), el administrador 
entra al servidor y ejecuta:
php artisan privacy:anonymize 2
*/