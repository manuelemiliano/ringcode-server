<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Usuario;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Jobs\ProcessAuditLog;
use App\Models\Catalogo;
use App\Models\Login;

class AnonymizeUser extends Command
{
    /** @var string */
    protected $signature = 'privacy:anonymize {user_id : El ID del usuario a anonimizar}';
    
    /** @var string */
    protected $description = 'Sobrescribe los datos personales de un usuario para cumplir con el Derecho al Olvido (GDPR/ISO).';

    /**
     * Ejecuta la anonimización del usuario.
     * @return int
     */
    public function handle(): int
    {
        /** @var string|null $idArgument */
        $idArgument = $this->argument('user_id');
        $id = is_string($idArgument) ? trim($idArgument) : '';

        // 1. Validación de entrada
        if ($id === '') {
            $this->error("El ID del usuario es requerido para la anonimización.");
            return Command::FAILURE;
        }

        /** @var Usuario|null $user */
        $user = Usuario::find($id);

        // 2. Validación de existencia (CORRECCIÓN CRÍTICA PARA NIVEL 8)
        // Si no validamos esto, Larastan asume que $user puede ser null y bloquea el acceso a propiedades.
        if (! $user) {
            $this->error("No se encontró ningún usuario con el ID: {$id}");
            return Command::FAILURE;
        }

        // --- A partir de aquí, Larastan sabe que $user NO es null ---

        $identificador = (string) $user->usuario;
        $nombreCompleto = (string) $user->nombres;

        if (!$this->confirm("¿Estás seguro de ANONIMIZAR al usuario {$identificador} ({$nombreCompleto})? Esta acción es IRREVERSIBLE.")) {
            $this->warn('Operación cancelada.');
            return Command::SUCCESS;
        }

        DB::transaction(function () use ($user) {
            // 3. Generar identificador anónimo único
            $anonString = 'ANONIMO_' . $user->id . '_' . Str::random(6);

            // 4. Sobrescribir PII (Datos Personales) - ISO 27001
            $user->nombres = 'Usuario';
            $user->apellido_paterno = 'Eliminado';
            $user->apellido_materno = null;
            $user->usuario = 'deleted_' . $user->id; 
            $user->correo = $anonString . '@system.local'; 
            $user->password = (string) bcrypt(Str::random(32)); 
            $user->remember_token = null;
            
            // 5. Gestión de estatus (Manejo de nulidad Nivel 8)
            $catSuspendido = Catalogo::where('catalogo', 'USR_SUSPENDIDO')->value('id');
            // Aseguramos que sea int para la asignación
            if (is_numeric($catSuspendido)) {
                $user->cat_status = (int) $catSuspendido;
            }

            // 6. Limpieza de relaciones
            $user->configuraciones()->delete();

            // 7. Invalidar sesiones (Nivel 8: Type Safety en query)
            Login::where('usuario_id', $user->id)->update(['open' => false]);

            $user->save();
            $user->delete(); // Soft Delete final
        });

        // 8. Auditoría (ISO 27001 - Trazabilidad)
        ProcessAuditLog::dispatch([
            'usuario_id'     => null, // Ya no existe, reportamos como sistema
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
        return Command::SUCCESS;
    }
}