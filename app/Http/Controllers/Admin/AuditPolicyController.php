<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\AuditPolicyRequest;
use App\Models\AuditPolicy;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use App\Models\Usuario;
use App\Services\Audit\AuditSanitizer;
use App\Services\Audit\ResolvedAuditPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditPolicyController extends Controller
{
    /**
     * 4. Gestor de Políticas de Auditoría (/administracion/auditoria/politicas).
     */
    public function index(Request $request): View
    {
        $rawFilterSlug = $request->input('permission_slug');
        $filterPermissionSlug = is_string($rawFilterSlug) ? trim($rawFilterSlug) : '';

        $scopes = AuditPolicyScope::cases();
        $captureModes = AuditCaptureMode::cases();
        $pageTitle = 'Políticas de Auditoría';

        return view('admin.auditoria.politicas.index', compact(
            'filterPermissionSlug',
            'scopes',
            'captureModes',
            'pageTitle',
        ));
    }

    /**
     * API KTDataTable Server-Side para audit_policies.
     */
    public function data(Request $request): JsonResponse
    {
        $query = AuditPolicy::query();

        $rawSearch = $request->input('search') ?? $request->input('query');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                /** @var \Illuminate\Database\Eloquent\Builder<AuditPolicy> $q */
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('permission_slug', 'like', "%{$search}%")
                    ->orWhere('module', 'like', "%{$search}%")
                    ->orWhere('event_key', 'like', "%{$search}%");
            });
        }

        $rawScope = $request->input('scope_type');
        if (is_string($rawScope) && in_array($rawScope, AuditPolicyScope::values(), true)) {
            $query->where('scope_type', $rawScope);
        }

        $rawMode = $request->input('capture_mode');
        if (is_string($rawMode) && in_array($rawMode, AuditCaptureMode::values(), true)) {
            $query->where('capture_mode', $rawMode);
        }

        $rawPermSlug = $request->input('permission_slug');
        if (is_string($rawPermSlug) && trim($rawPermSlug) !== '') {
            $query->where('permission_slug', trim($rawPermSlug));
        }

        $rawSortField = $request->input('sortField');
        $sortField = is_string($rawSortField) ? trim($rawSortField) : 'updated_at';
        $allowedSorts = ['id', 'name', 'scope_type', 'capture_mode', 'sampling_rate', 'retention_days', 'is_active', 'priority', 'updated_at'];
        if (! in_array($sortField, $allowedSorts, true)) {
            $sortField = 'updated_at';
        }

        $rawSortOrder = $request->input('sortOrder');
        $direction = is_string($rawSortOrder) && strtolower($rawSortOrder) === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sortField, $direction);

        $rawSize = $request->input('size') ?? $request->input('pageSize', 10);
        $perPage = is_numeric($rawSize) ? max(1, min((int) $rawSize, 100)) : 10;

        $policies = $query->paginate($perPage);

        /** @var \Illuminate\Pagination\LengthAwarePaginator<int, AuditPolicy> $policies */
        $data = $policies->getCollection()->transform(static function (AuditPolicy $policy): array {
            $target = match ($policy->scope_type) {
                AuditPolicyScope::Permission => $policy->permission_slug ?? '-',
                AuditPolicyScope::Module => $policy->module ?? '-',
                AuditPolicyScope::Event => $policy->event_key ?? '-',
                AuditPolicyScope::Global => 'Política Global',
            };

            return [
                'id' => $policy->id,
                'name' => $policy->name,
                'description' => $policy->description ?? '',
                'scope_type' => $policy->scope_type->value,
                'scope_label' => $policy->scope_type->label(),
                'target' => $target,
                'capture_mode' => $policy->capture_mode->value,
                'capture_mode_label' => $policy->capture_mode->label(),
                'sampling_rate' => $policy->sampling_rate,
                'retention_days' => $policy->retention_days,
                'is_active' => $policy->is_active,
                'is_auditable' => $policy->is_auditable,
                'legal_hold_default' => $policy->legal_hold_default,
                'edit_url' => route('admin.auditoria.politicas.edit', $policy->id),
                'destroy_url' => route('admin.auditoria.politicas.destroy', $policy->id),
                'toggle_url' => route('admin.auditoria.politicas.toggle', $policy->id),
                'actions' => 'view',
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $policies->total(),
            'page' => $policies->currentPage(),
            'pageSize' => $policies->perPage(),
            'totalPages' => $policies->lastPage(),
        ]);
    }

    /**
     * Formulario de creación (soporta ?permission_slug= desde la matriz de Permisos).
     */
    public function create(Request $request): View
    {
        $policy = new AuditPolicy([
            'scope_type' => AuditPolicyScope::Permission,
            'capture_mode' => AuditCaptureMode::PayloadFiltered,
            'is_active' => true,
            'is_auditable' => true,
            'inherit_global_pii' => true,
            'sampling_rate' => 100,
            'legal_hold_default' => false,
            'priority' => 0,
        ]);

        $rawSlug = $request->input('permission_slug');
        if (is_string($rawSlug) && trim($rawSlug) !== '') {
            $slug = trim($rawSlug);
            $policy->scope_type = AuditPolicyScope::Permission;
            $policy->permission_slug = $slug;
            $policy->name = 'Política para ' . $slug;
        }

        return $this->renderForm($policy, 'Nueva Política de Auditoría');
    }

    /**
     * Guarda una nueva política (AuditPolicyObserver invalida Cache::tags(['audit_policies'])).
     */
    public function store(AuditPolicyRequest $request): RedirectResponse
    {
        /** @var Usuario|null $user */
        $user = auth()->user();

        $validated = $request->validated();
        $validated['created_by'] = $user?->id;
        $validated['updated_by'] = $user?->id;

        AuditPolicy::create($validated);

        return redirect()
            ->route('admin.auditoria.politicas.index')
            ->with('success', 'Política de auditoría creada y aplicada en caché Redis.');
    }

    /**
     * Formulario de edición de política existente.
     */
    public function edit(AuditPolicy $policy): View
    {
        return $this->renderForm($policy, 'Editar Política de Auditoría');
    }

    /**
     * Actualiza política existente (AuditPolicyObserver invalida Cache::tags(['audit_policies'])).
     */
    public function update(AuditPolicyRequest $request, AuditPolicy $policy): RedirectResponse
    {
        /** @var Usuario|null $user */
        $user = auth()->user();

        $validated = $request->validated();
        $validated['updated_by'] = $user?->id;

        $policy->update($validated);

        return redirect()
            ->route('admin.auditoria.politicas.index')
            ->with('success', 'Política de auditoría actualizada y caché invalidada en caliente.');
    }

    /**
     * Elimina una política (AuditPolicyObserver invalida caché).
     */
    public function destroy(AuditPolicy $policy): RedirectResponse
    {
        $policy->delete();

        return redirect()
            ->route('admin.auditoria.politicas.index')
            ->with('success', 'Política de auditoría eliminada correctamente.');
    }

    /**
     * Alterna estado activo/inactivo vía AJAX.
     */
    public function toggleActive(AuditPolicy $policy): JsonResponse
    {
        /** @var Usuario|null $user */
        $user = auth()->user();

        $policy->is_active = ! $policy->is_active;
        $policy->updated_by = $user?->id;
        $policy->save();

        return response()->json([
            'ok' => true,
            'is_active' => $policy->is_active,
        ]);
    }

    /**
     * Buscador AJAX de permisos con `auditable = 1` para el selector de alcance.
     */
    public function searchPermissions(Request $request): JsonResponse
    {
        $rawQuery = $request->input('q', '');
        $term = is_string($rawQuery) ? trim($rawQuery) : '';

        $query = Permission::query()->where('auditable', true)->orderBy('slug');

        if ($term !== '') {
            $query->where(function ($q) use ($term): void {
                /** @var \Illuminate\Database\Eloquent\Builder<Permission> $q */
                $q->where('slug', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('module', 'like', "%{$term}%");
            });
        }

        $items = $query->limit(30)->get(['id', 'slug', 'name', 'module'])->map(static function (Permission $p): array {
            return [
                'id' => $p->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'module' => $p->module,
            ];
        })->values();

        return response()->json(['items' => $items]);
    }

    /**
     * Sandbox de Sanitización en vivo: simula cómo quedaría persistido un JSON bajo la regla actual.
     */
    public function sandbox(Request $request, AuditSanitizer $sanitizer): JsonResponse
    {
        $rawSample = $request->input('sample_json', '{}');
        if (! is_string($rawSample) || trim($rawSample) === '') {
            return response()->json(['ok' => false, 'message' => 'Proporciona un JSON de ejemplo válido.'], 422);
        }

        try {
            $decoded = json_decode($rawSample, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return response()->json(['ok' => false, 'message' => 'JSON inválido: ' . $e->getMessage()], 422);
        }

        if (! is_array($decoded)) {
            return response()->json(['ok' => false, 'message' => 'El JSON de ejemplo debe ser un objeto o arreglo.'], 422);
        }

        $rawMode = $request->input('capture_mode', AuditCaptureMode::PayloadFiltered->value);
        $captureMode = is_string($rawMode)
            ? (AuditCaptureMode::tryFrom($rawMode) ?? AuditCaptureMode::PayloadFiltered)
            : AuditCaptureMode::PayloadFiltered;

        $allowlist = $this->parseListInput($request->input('allowlist'));
        $denylist = $this->parseListInput($request->input('denylist'));
        $maskedFields = $this->parseListInput($request->input('masked_fields'));
        $inheritGlobalPii = $request->boolean('inherit_global_pii', true);

        if ($inheritGlobalPii) {
            $globalPii = ResolvedAuditPolicy::normalizeStringList(ConfiguracionSistema::getValor('security_pii_fields', []));
            $maskedFields = array_values(array_unique(array_merge($globalPii, $maskedFields)));
        }

        if ($denylist === []) {
            $denylist = ResolvedAuditPolicy::normalizeStringList(config('audit.defaults.denylist', []));
        }

        $simulatedPolicy = new ResolvedAuditPolicy(
            policyId: null,
            source: 'sandbox',
            policyName: 'Simulación Sandbox',
            auditable: true,
            captureMode: $captureMode,
            allowlist: $allowlist,
            denylist: $denylist,
            maskedFields: $maskedFields,
            samplingRate: 100,
            retentionDays: 1825,
            legalHoldDefault: false,
        );

        $payloadResult = $sanitizer->sanitizePayload($decoded, $simulatedPolicy);

        $rawSampleUrl = $request->input('sample_url');
        $urlResult = is_string($rawSampleUrl) && trim($rawSampleUrl) !== ''
            ? $sanitizer->sanitizeUrl(trim($rawSampleUrl), $simulatedPolicy)
            : null;

        $allRedacted = array_values(array_unique(array_merge(
            $payloadResult->redactedFields,
            $urlResult !== null ? $urlResult['redacted_fields'] : [],
        )));

        return response()->json([
            'ok' => true,
            'capture_mode' => $captureMode->value,
            'sanitized_payload' => $payloadResult->data,
            'sanitized_url' => $urlResult['url'] ?? null,
            'redacted_fields' => $allRedacted,
            'excluded_fields' => $payloadResult->excludedFields,
        ]);
    }

    private function renderForm(AuditPolicy $policy, string $pageTitle): View
    {
        $scopes = AuditPolicyScope::cases();
        $captureModes = AuditCaptureMode::cases();

        $modules = Permission::query()
            ->select('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module')
            ->filter(static fn (mixed $m): bool => is_string($m) && $m !== '')
            ->values();

        $auditablePermissions = Permission::query()
            ->where('auditable', true)
            ->orderBy('slug')
            ->get(['slug', 'name', 'module']);

        $globalPiiFields = ResolvedAuditPolicy::normalizeStringList(
            ConfiguracionSistema::getValor('security_pii_fields', []),
        );

        $globalRetentionDays = ConfiguracionSistema::getValor('security_log_retention_days', 1825);
        $globalRetentionInt = is_numeric($globalRetentionDays) ? (int) $globalRetentionDays : 1825;

        return view('admin.auditoria.politicas.form', compact(
            'policy',
            'scopes',
            'captureModes',
            'modules',
            'auditablePermissions',
            'globalPiiFields',
            'globalRetentionInt',
            'pageTitle',
        ));
    }

    /**
     * @return list<string>
     */
    private function parseListInput(mixed $raw): array
    {
        if (is_array($raw)) {
            return ResolvedAuditPolicy::normalizeStringList($raw);
        }

        if (is_string($raw) && trim($raw) !== '') {
            $parts = preg_split('/[\r\n,]+/', trim($raw)) ?: [];

            return ResolvedAuditPolicy::normalizeStringList($parts);
        }

        return [];
    }
}
