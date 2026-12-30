<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Organigrama;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\Organigrama\MermaidOrganigramaImportService;
use App\Services\Organigrama\OrganigramaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrganigramaImportacionController extends Controller
{
    public function __construct(
        private readonly MermaidOrganigramaImportService $importService,
        private readonly OrganigramaService $organigramaService
    ) {
    }

    public function index(): View
    {
        return view('admin.organigrama.importacion', [
            'pageTitle' => 'Importación Mermaid',
            'tiposUnidad' => $this->organigramaService->obtenerTiposUnidad(true),
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'plantillaEjemplo' => $this->importService->plantillaEjemplo(),
            'promptIa' => $this->importService->generarPromptParaIa(),
            'requierePassword' => $this->organigramaService->requierePasswordParaModificar(),
            'versionVigente' => $this->organigramaService->versionVigente(),
            'ssoOrganigramaSync' => $this->organigramaService->esGestionadoPorSso(),
        ]);
    }

    public function validar(Request $request): JsonResponse
    {
        $contenido = $this->extraerContenido($request);
        if (trim($contenido) === '') {
            return response()->json([
                'message' => 'Debes subir un archivo .mmd/.txt o pegar el código Mermaid para validar.',
            ], 422);
        }

        $resultado = $this->importService->validar($contenido);
        $previewToken = null;

        if ($resultado['valid']) {
            /** @var Usuario $actor */
            $actor = $request->user();
            $previewToken = Str::uuid()->toString();
            Cache::put("org_mermaid_preview:{$actor->id}:{$previewToken}", $contenido, now()->addMinutes(20));
        }

        return response()->json([
            'valid' => $resultado['valid'],
            'preview_token' => $previewToken,
            'errors' => $resultado['errors'],
            'warnings' => $resultado['warnings'],
            'summary' => $resultado['summary'],
            'parsed' => $resultado['parsed'],
            'requiere_password' => $this->organigramaService->requierePasswordParaModificar(),
        ]);
    }

    public function aplicar(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        $rawToken = $request->input('preview_token');
        $token = is_string($rawToken) ? trim($rawToken) : '';
        $contenido = '';

        if ($token !== '') {
            $cached = Cache::get("org_mermaid_preview:{$actor->id}:{$token}");
            if (is_string($cached)) {
                $contenido = $cached;
            }
        }

        if (trim($contenido) === '') {
            $contenido = $this->extraerContenido($request);
        }

        if (trim($contenido) === '') {
            return response()->json([
                'message' => 'La previsualización expiró o no se recibió contenido Mermaid. Vuelve a ejecutar la prueba.',
            ], 422);
        }

        $rawPassword = $request->input('password');
        $password = is_string($rawPassword) ? $rawPassword : null;

        $resultado = $this->importService->aplicar($contenido, $actor, $password);

        if ($token !== '') {
            Cache::forget("org_mermaid_preview:{$actor->id}:{$token}");
        }

        $borrador = $resultado['borrador'];

        return response()->json([
            'message' => "Importación aplicada correctamente en el borrador v{$borrador->numero_version}.",
            'borrador_id' => $borrador->id,
            'borrador_version' => $borrador->numero_version,
            'summary' => $resultado['summary'],
            'usuarios_creados' => $resultado['usuarios_creados'],
            'diagram_url' => route('admin.organigrama.index', ['version_id' => $borrador->id]),
        ]);
    }

    public function descargarPlantilla(): Response
    {
        return response($this->importService->plantillaEjemplo(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_organigrama.mmd"',
        ]);
    }

    public function descargarPlantillaExcel(): BinaryFileResponse
    {
        $path = resource_path('organigrama/plantilla_organigrama.xlsx');
        if (! is_file($path)) {
            abort(404, 'La plantilla Excel no se encuentra disponible.');
        }

        return response()->download($path, 'plantilla_organigrama.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function descargarDemo(): Response
    {
        $path = resource_path('organigrama/organigrama-demo.md');
        if (! is_file($path)) {
            abort(404, 'El archivo demostrativo no se encuentra disponible.');
        }

        $contenido = file_get_contents($path);
        if (! is_string($contenido)) {
            abort(500, 'No se pudo leer el archivo demostrativo.');
        }

        return response($contenido, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="organigrama-demo.md"',
        ]);
    }

    private function extraerContenido(Request $request): string
    {
        if ($request->hasFile('archivo')) {
            $request->validate([
                'archivo' => ['file', 'max:2048'],
            ]);
            $file = $request->file('archivo');
            if ($file !== null) {
                $bytes = $file->get();

                return is_string($bytes) ? $bytes : '';
            }
        }

        $raw = $request->input('contenido');

        return is_string($raw) ? $raw : '';
    }
}
