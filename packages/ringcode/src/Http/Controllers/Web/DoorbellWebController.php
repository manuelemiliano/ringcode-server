<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use RingCode\Jobs\SendInvitationNotificationJob;
use RingCode\Models\Doorbell;
use RingCode\Models\DoorbellMember;
use RingCode\Models\Invitation;
use RingCode\Services\QrCodeService;
use RingCode\Services\TemporaryCodeService;

class DoorbellWebController extends Controller
{
    /** @var array<string, string> */
    public const ASSET_CATEGORIES = [
        'home' => 'Casa',
        'apartment' => 'Departamento',
        'office' => 'Oficina',
        'vehicle' => 'Vehículo',
        'object' => 'Objeto / Mascota',
        'flyer' => 'Volante / Negocio',
    ];

    public function __construct(
        private readonly QrCodeService $qrCodeService,
        private readonly TemporaryCodeService $codeService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Usuario $user */
        $user = $request->user();

        $roleFilter = $request->string('role')->toString();
        $search = trim($request->string('q')->toString());

        $baseQuery = Doorbell::query()
            ->where(static function ($q) use ($user): void {
                $q->where('owner_id', $user->id)
                    ->orWhereHas('memberRecords', static function ($sub) use ($user): void {
                        $sub->where('user_id', $user->id);
                    });
            });

        $allDoorbells = (clone $baseQuery)->get();
        $stats = [
            'total' => $allDoorbells->count(),
            'owned' => $allDoorbells->where('owner_id', $user->id)->count(),
            'shared' => $allDoorbells->where('owner_id', '!=', $user->id)->count(),
            'paused' => $allDoorbells->filter(static fn (Doorbell $d): bool => $d->isPaused())->count(),
        ];

        $query = (clone $baseQuery)
            ->with(['parentDoorbell', 'owner'])
            ->withCount(['units', 'memberRecords', 'callLogs']);

        if ($roleFilter === DoorbellMember::ROLE_OWNER) {
            $query->where('owner_id', $user->id);
        } elseif ($roleFilter === DoorbellMember::ROLE_MEMBER) {
            $query->where('owner_id', '!=', $user->id);
        }

        if ($search !== '') {
            $query->where(static function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('unit_label', 'like', "%{$search}%")
                    ->orWhere('asset_category', 'like', "%{$search}%");
            });
        }

        $doorbells = $query->orderByDesc('created_at')->paginate(12)->withQueryString();

        $minRadius = $this->configInt('ringcode.geofence.min_radius_meters', 10);
        $maxRadius = max($minRadius, $this->configInt('ringcode.geofence.max_radius_meters', 5000));
        $defaultRadius = $this->configInt('ringcode.geofence.default_radius_meters', 100);

        return view('ringcode::admin.doorbells.index', [
            'pageTitle' => 'Mis Timbres — Ring Code',
            'doorbells' => $doorbells,
            'stats' => $stats,
            'roleFilter' => $roleFilter,
            'search' => $search,
            'categories' => self::ASSET_CATEGORIES,
            'defaultRadius' => $defaultRadius,
            'minRadius' => $minRadius,
            'maxRadius' => $maxRadius,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $minRadius = max(1, $this->configInt('ringcode.geofence.min_radius_meters', 10));
        $maxRadius = max($minRadius, $this->configInt('ringcode.geofence.max_radius_meters', 5000));
        $defaultRadius = $this->configInt('ringcode.geofence.default_radius_meters', 100);

        $geofenceEnabled = $request->boolean('geofence_enabled');

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'type' => ['required', 'string', Rule::in([Doorbell::TYPE_INDIVIDUAL, Doorbell::TYPE_CONDOMINIUM])],
            'asset_category' => ['nullable', 'string', 'max:64'],
            'lat' => $geofenceEnabled ? ['required', 'numeric', 'between:-90,90'] : ['nullable', 'numeric', 'between:-90,90'],
            'lng' => $geofenceEnabled ? ['required', 'numeric', 'between:-180,180'] : ['nullable', 'numeric', 'between:-180,180'],
            'radius_meters' => ['nullable', 'integer', "min:{$minRadius}", "max:{$maxRadius}"],
        ]);

        $doorbell = Doorbell::query()->create([
            'owner_id' => $user->id,
            'name' => is_string($validated['name']) ? trim($validated['name']) : '',
            'type' => $validated['type'],
            'asset_category' => is_string($validated['asset_category'] ?? null) && $validated['asset_category'] !== ''
                ? $validated['asset_category']
                : 'home',
            'geofence_enabled' => $geofenceEnabled,
            'lat' => isset($validated['lat']) && is_numeric($validated['lat']) ? (float) $validated['lat'] : null,
            'lng' => isset($validated['lng']) && is_numeric($validated['lng']) ? (float) $validated['lng'] : null,
            'radius_meters' => isset($validated['radius_meters']) && is_numeric($validated['radius_meters'])
                ? (int) $validated['radius_meters']
                : $defaultRadius,
        ]);

        DoorbellMember::query()->create([
            'doorbell_id' => $doorbell->id,
            'user_id' => $user->id,
            'role' => DoorbellMember::ROLE_OWNER,
            'created_at' => now(),
        ]);

        return redirect()
            ->route('ringcode.doorbells.show', $doorbell->uuid)
            ->with('success', "Timbre '{$doorbell->name}' creado correctamente.");
    }

    public function show(Request $request, string $uuid): View
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()
            ->where('uuid', $uuid)
            ->with([
                'owner',
                'parentDoorbell',
                'memberRecords.user',
                'units.owner',
                'invitations' => static fn ($q) => $q->with('inviter')->orderByDesc('created_at')->limit(20),
                'callLogs' => static fn ($q) => $q->with('answeredBy')->orderByDesc('started_at')->limit(10),
            ])
            ->withCount(['units', 'memberRecords', 'callLogs'])
            ->firstOrFail();

        abort_unless($doorbell->hasAccess($user), 403, 'No tienes acceso a este timbre.');

        return view('ringcode::admin.doorbells.show', [
            'pageTitle' => "{$doorbell->name} — Ring Code",
            'doorbell' => $doorbell,
            'isOwner' => $doorbell->isOwner($user),
            'qrSvg' => $this->qrCodeService->renderSvg($doorbell),
            'categories' => self::ASSET_CATEGORIES,
            'minRadius' => $this->configInt('ringcode.geofence.min_radius_meters', 10),
            'maxRadius' => $this->configInt('ringcode.geofence.max_radius_meters', 5000),
            'generatedInviteCode' => session('generated_invite_code'),
            'generatedInviteExpires' => session('generated_invite_expires'),
        ]);
    }

    public function update(Request $request, string $uuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($doorbell->isOwner($user), 403, 'Solo el propietario puede editar este timbre.');

        $minRadius = max(1, $this->configInt('ringcode.geofence.min_radius_meters', 10));
        $maxRadius = max($minRadius, $this->configInt('ringcode.geofence.max_radius_meters', 5000));
        $geofenceEnabled = $request->boolean('geofence_enabled');

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'asset_category' => ['required', 'string', 'max:64'],
            'lat' => $geofenceEnabled ? ['required', 'numeric', 'between:-90,90'] : ['nullable', 'numeric', 'between:-90,90'],
            'lng' => $geofenceEnabled ? ['required', 'numeric', 'between:-180,180'] : ['nullable', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', "min:{$minRadius}", "max:{$maxRadius}"],
        ]);

        $doorbell->forceFill([
            'name' => is_string($validated['name']) ? trim($validated['name']) : $doorbell->name,
            'asset_category' => is_string($validated['asset_category']) ? $validated['asset_category'] : $doorbell->asset_category,
            'geofence_enabled' => $geofenceEnabled,
            'lat' => isset($validated['lat']) && is_numeric($validated['lat']) ? (float) $validated['lat'] : null,
            'lng' => isset($validated['lng']) && is_numeric($validated['lng']) ? (float) $validated['lng'] : null,
            'radius_meters' => is_numeric($validated['radius_meters']) ? (int) $validated['radius_meters'] : $doorbell->radius_meters,
        ])->save();

        return redirect()
            ->route('ringcode.doorbells.show', $doorbell->uuid)
            ->with('success', 'Configuración del timbre actualizada.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($doorbell->isOwner($user), 403, 'Solo el propietario puede eliminar este timbre.');

        $name = $doorbell->name;
        $doorbell->delete();

        return redirect()
            ->route('ringcode.doorbells.index')
            ->with('success', "Timbre '{$name}' eliminado correctamente.");
    }

    public function pause(Request $request, string $uuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($doorbell->hasAccess($user), 403, 'No tienes acceso a este timbre.');

        /** @var array{duration_preset: string, paused_until?: string|null, pause_message?: string|null} $validated */
        $validated = $request->validate([
            'duration_preset' => ['required', 'string', Rule::in(['2h', '8h', '1w', 'indefinite', 'custom'])],
            'paused_until' => ['nullable', 'required_if:duration_preset,custom', 'date', 'after:now'],
            'pause_message' => ['nullable', 'string', 'max:500'],
        ]);

        $preset = $validated['duration_preset'];
        $now = CarbonImmutable::now();

        $isIndefinite = $preset === 'indefinite';
        $pausedUntil = match ($preset) {
            '2h' => $now->addHours(2),
            '8h' => $now->addHours(8),
            '1w' => $now->addWeek(),
            'custom' => isset($validated['paused_until']) ? CarbonImmutable::parse($validated['paused_until']) : null,
            default => null,
        };

        $doorbell->forceFill([
            'is_indefinitely_paused' => $isIndefinite,
            'paused_until' => $pausedUntil,
            'pause_message' => isset($validated['pause_message']) && trim($validated['pause_message']) !== ''
                ? trim($validated['pause_message'])
                : $doorbell->pause_message,
        ])->save();

        return redirect()->back()->with('success', "Modo pausa activado en '{$doorbell->name}'.");
    }

    public function resume(Request $request, string $uuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($doorbell->hasAccess($user), 403, 'No tienes acceso a este timbre.');

        $doorbell->forceFill([
            'is_indefinitely_paused' => false,
            'paused_until' => null,
            'pause_message' => null,
        ])->save();

        return redirect()->back()->with('success', "Timbre '{$doorbell->name}' reactivado.");
    }

    public function qrDownload(Request $request, string $uuid): Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($doorbell->hasAccess($user), 403, 'No tienes acceso a este timbre.');

        $svg = $this->qrCodeService->renderSvg($doorbell);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => "{$disposition}; filename=\"ringcode-{$doorbell->uuid}.svg\"",
        ]);
    }

    public function inviteEmail(Request $request, string $uuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($doorbell->isOwner($user), 403, 'Solo el propietario puede invitar miembros.');

        /** @var array{email: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $invitee = Usuario::query()->where('correo', $email)->first();

        if (! $invitee instanceof Usuario) {
            return redirect()->back()->with('error', 'El usuario invitado debe tener una cuenta registrada.');
        }

        if ($doorbell->hasAccess($invitee)) {
            return redirect()->back()->with('warning', 'Este usuario ya tiene acceso al timbre.');
        }

        $existingPending = Invitation::query()
            ->where('doorbell_id', $doorbell->id)
            ->where('invitee_email', $email)
            ->where('status', Invitation::STATUS_PENDING)
            ->exists();

        if ($existingPending) {
            return redirect()->back()->with('warning', 'Ya existe una invitación pendiente para este correo.');
        }

        $invitation = Invitation::query()->create([
            'doorbell_id' => $doorbell->id,
            'inviter_id' => $user->id,
            'invitee_email' => $email,
            'status' => Invitation::STATUS_PENDING,
        ]);

        SendInvitationNotificationJob::dispatch($invitation->id);

        return redirect()
            ->route('ringcode.doorbells.show', $doorbell->uuid)
            ->with('success', "Invitación enviada a {$email}.");
    }

    public function generateInviteCode(Request $request, string $uuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($doorbell->isOwner($user), 403, 'Solo el propietario puede generar códigos de invitación.');

        $issued = $this->codeService->issueDoorbellInviteCode($doorbell->id, $user->id);

        return redirect()
            ->route('ringcode.doorbells.show', $doorbell->uuid)
            ->with('success', 'Código temporal de 8 dígitos generado.')
            ->with('generated_invite_code', $issued['code'])
            ->with('generated_invite_expires', $issued['expires_at']->format('d/m/Y H:i:s'));
    }

    public function removeMember(Request $request, string $uuid, int $userId): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbell = Doorbell::query()->where('uuid', $uuid)->firstOrFail();

        $isOwner = $doorbell->isOwner($user);
        $isSelf = (int) $user->id === $userId;

        abort_unless($isOwner || $isSelf, 403, 'No tienes permiso para expulsar a este miembro.');

        if ($userId === (int) $doorbell->owner_id) {
            return redirect()->back()->with('error', 'El propietario no puede ser expulsado del timbre.');
        }

        DoorbellMember::query()
            ->where('doorbell_id', $doorbell->id)
            ->where('user_id', $userId)
            ->delete();

        if ($isSelf) {
            return redirect()
                ->route('ringcode.doorbells.index')
                ->with('success', "Has salido del timbre '{$doorbell->name}'.");
        }

        return redirect()
            ->route('ringcode.doorbells.show', $doorbell->uuid)
            ->with('success', 'Miembro desvinculado del timbre.');
    }

    public function storeUnit(Request $request, string $uuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $condominium = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($condominium->isOwner($user), 403, 'Solo el propietario del condominio puede agregar unidades.');

        if (! $condominium->isCondominium()) {
            return redirect()->back()->with('error', 'Solo los timbres tipo condominio admiten unidades interiores.');
        }

        /** @var array{unit_label: string, owner_email: string} $validated */
        $validated = $request->validate([
            'unit_label' => ['required', 'string', 'min:1', 'max:100'],
            'owner_email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $unitLabel = trim($validated['unit_label']);
        $ownerEmail = strtolower(trim($validated['owner_email']));

        $unitOwner = Usuario::query()->where('correo', $ownerEmail)->first();
        if (! $unitOwner instanceof Usuario) {
            return redirect()->back()->with('error', 'No existe una cuenta registrada con el correo proporcionado.');
        }

        if ($condominium->units()->where('unit_label', $unitLabel)->exists()) {
            return redirect()->back()->with('warning', 'Ya existe una unidad con esa etiqueta en este condominio.');
        }

        $unit = Doorbell::query()->create([
            'owner_id' => $unitOwner->id,
            'parent_doorbell_id' => $condominium->id,
            'unit_label' => $unitLabel,
            'name' => "{$condominium->name} - {$unitLabel}",
            'type' => Doorbell::TYPE_INDIVIDUAL,
            'asset_category' => 'apartment',
            'geofence_enabled' => $condominium->geofence_enabled,
            'lat' => $condominium->lat,
            'lng' => $condominium->lng,
            'radius_meters' => $condominium->radius_meters,
        ]);

        DoorbellMember::query()->create([
            'doorbell_id' => $unit->id,
            'user_id' => $unitOwner->id,
            'role' => DoorbellMember::ROLE_OWNER,
            'created_at' => now(),
        ]);

        return redirect()
            ->route('ringcode.doorbells.show', $condominium->uuid)
            ->with('success', "Unidad '{$unitLabel}' agregada y vinculada a {$ownerEmail}.");
    }

    public function destroyUnit(Request $request, string $uuid, string $unitUuid): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $condominium = Doorbell::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($condominium->isOwner($user), 403, 'Solo el propietario del condominio puede desvincular unidades.');

        $unit = $condominium->units()->where('uuid', $unitUuid)->firstOrFail();
        $label = $unit->unit_label ?? $unit->name;
        $unit->delete();

        return redirect()
            ->route('ringcode.doorbells.show', $condominium->uuid)
            ->with('success', "Unidad '{$label}' desvinculada del condominio.");
    }

    private function configInt(string $key, int $default): int
    {
        $raw = config($key, $default);

        return is_numeric($raw) ? (int) $raw : $default;
    }
}
