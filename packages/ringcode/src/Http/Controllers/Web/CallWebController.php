<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RingCode\Models\CallLog;
use RingCode\Models\Doorbell;
use RingCode\Services\VisitorBlockingService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallWebController extends Controller
{
    public function __construct(
        private readonly VisitorBlockingService $blockingService,
    ) {}
    public function index(Request $request): View
    {
        /** @var Usuario $user */
        $user = $request->user();

        $doorbells = Doorbell::query()
            ->where(static function ($q) use ($user): void {
                $q->where('owner_id', $user->id)
                    ->orWhereHas('memberRecords', static function ($sub) use ($user): void {
                        $sub->where('user_id', $user->id);
                    });
            })
            ->orderBy('name')
            ->get();

        $accessibleIds = $doorbells->pluck('id')->all();

        $selectedDoorbellUuid = $request->string('doorbell')->toString();
        $selectedStatus = $request->string('status')->toString();

        $query = CallLog::query()
            ->with(['doorbell', 'answeredBy'])
            ->whereIn('doorbell_id', $accessibleIds);

        if ($selectedDoorbellUuid !== '') {
            $selectedDoorbell = $doorbells->firstWhere('uuid', $selectedDoorbellUuid);
            if ($selectedDoorbell instanceof Doorbell) {
                $query->where('doorbell_id', $selectedDoorbell->id);
            }
        }

        if (in_array($selectedStatus, [
            CallLog::STATUS_RINGING,
            CallLog::STATUS_ANSWERED,
            CallLog::STATUS_MISSED,
            CallLog::STATUS_CANCELLED,
            CallLog::STATUS_ENDED,
        ], true)) {
            $query->where('status', $selectedStatus);
        }

        $calls = $query->orderByDesc('started_at')->paginate(15)->withQueryString();

        /** @var \Illuminate\Database\Eloquent\Collection<int, CallLog> $pageCalls */
        $pageCalls = $calls->getCollection();
        $blockedCallIds = $this->blockingService->blockedCallLogIdMap($pageCalls, $user);

        return view('ringcode::admin.calls.index', [
            'pageTitle' => 'Bitácora de Llamadas — Ring Code',
            'calls' => $calls,
            'blockedCallIds' => $blockedCallIds,
            'doorbells' => $doorbells,
            'selectedDoorbellUuid' => $selectedDoorbellUuid,
            'selectedStatus' => $selectedStatus,
        ]);
    }

    public function snapshot(Request $request, string $uuid): StreamedResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $call = CallLog::query()
            ->with('doorbell')
            ->where('uuid', $uuid)
            ->firstOrFail();

        abort_unless($call->doorbell->hasAccess($user), 403, 'No tienes acceso a esta captura.');
        abort_if($call->snapshot_path === null || $call->snapshot_path === '', 404, 'Snapshot no disponible.');

        $rawDisk = config('ringcode.snapshots.disk', 'local');
        $disk = Storage::disk(is_string($rawDisk) && $rawDisk !== '' ? $rawDisk : 'local');

        abort_unless($disk->exists($call->snapshot_path), 404, 'La captura ya expiró o fue eliminada.');

        return $disk->response($call->snapshot_path);
    }
}
