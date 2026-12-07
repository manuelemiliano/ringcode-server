<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\CreateDatabaseBackup;
use App\Jobs\RestoreDatabaseBackup;
use App\Services\DatabaseBackupIntegrityService;
use App\Services\DatabaseBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DatabaseBackupController extends Controller
{
    public function __construct(
        private readonly DatabaseBackupService $backups,
        private readonly DatabaseBackupIntegrityService $integrity,
    ) {}

    public function index(): View
    {
        return view('admin.backups.index', [
            'pageTitle' => 'Database Backup',
            'sourceCatalog' => $this->backups->sourceCatalog(),
            'backups' => $this->backups->listBackups(),
            'backupDisk' => $this->backups->diskName(),
            'backupPrefix' => $this->backups->prefix(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'full' => ['sometimes', 'boolean'],
            'sql_tables' => ['sometimes', 'array'],
            'sql_tables.*' => ['string', 'max:190'],
            'mongo_collections' => ['sometimes', 'array'],
            'mongo_collections.*' => ['string', 'max:190'],
        ]);
        $full = (bool) ($validated['full'] ?? false);
        $toStringList = static function (mixed $value): array {
            if (! is_array($value)) {
                return [];
            }

            $items = [];
            foreach ($value as $item) {
                if (is_string($item)) {
                    $items[] = $item;
                }
            }

            return $items;
        };
        $sqlTables = $toStringList($validated['sql_tables'] ?? []);
        $mongoCollections = $toStringList($validated['mongo_collections'] ?? []);

        if (! $full && $sqlTables === [] && $mongoCollections === []) {
            return back()->withErrors(['selection' => 'Selecciona al menos una tabla o colección, o elige respaldo total.']);
        }

        $id = (string) Str::uuid();
        $authId = auth()->id();
        $requestedBy = null;
        if (is_int($authId)) {
            $requestedBy = $authId;
        } elseif (is_string($authId) && ctype_digit($authId)) {
            $requestedBy = (int) $authId;
        }

        $this->backups->createPendingManifest($id, [
            'full' => $full,
            'sql_tables' => $sqlTables,
            'mongo_collections' => $mongoCollections,
        ], $requestedBy);
        CreateDatabaseBackup::dispatch($id);

        return redirect()->route('admin.backups.index')->with('success', 'El respaldo fue agregado a la cola. Permanecerá como Pendiente hasta que un worker lo procese.');
    }

    public function preflight(string $backup): JsonResponse
    {
        return response()->json($this->integrity->validate($backup));
    }

    public function restore(Request $request, string $backup): RedirectResponse
    {
        $request->validate([
            'confirmation' => ['required', 'in:RESTORE'],
            'integrity_acknowledged' => ['sometimes', 'boolean'],
        ]);
        $manifest = $this->backups->readManifest($backup);
        if (! in_array($manifest['status'] ?? null, [DatabaseBackupService::STATUS_SUCCEEDED, DatabaseBackupService::STATUS_RESTORED], true)) {
            return back()->withErrors(['restore' => 'Solo se pueden restaurar respaldos completados correctamente.']);
        }

        $integrity = $this->integrity->validate($backup);
        if (($integrity['status'] ?? null) === DatabaseBackupIntegrityService::STATUS_BLOCKED) {
            return back()->withErrors([
                'restore' => 'La restauración fue bloqueada por dependencias referenciales faltantes.',
            ]);
        }

        $allowWarnings = $request->boolean('integrity_acknowledged');
        if (($integrity['status'] ?? null) === DatabaseBackupIntegrityService::STATUS_WARNING && ! $allowWarnings) {
            return back()->withErrors([
                'restore' => 'Debes aceptar las advertencias de integridad antes de restaurar.',
            ]);
        }

        RestoreDatabaseBackup::dispatch($backup, $allowWarnings);

        return redirect()->route('admin.backups.index')->with('success', 'La restauración fue programada. El estado se actualizará desde el manifiesto en MinIO.');
    }

    public function destroy(string $backup): RedirectResponse
    {
        $this->backups->deleteBackup($backup);

        return redirect()->route('admin.backups.index')->with('success', 'El respaldo y todos sus archivos fueron eliminados de MinIO.');
    }
}
