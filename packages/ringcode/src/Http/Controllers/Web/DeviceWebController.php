<?php

declare(strict_types=1);

namespace RingCode\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RingCode\Models\UserDevice;

class DeviceWebController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Usuario $user */
        $user = $request->user();

        $devices = UserDevice::query()
            ->where('user_id', $user->id)
            ->orderByDesc('last_active_at')
            ->get();

        return view('ringcode::admin.devices.index', [
            'pageTitle' => 'Mis Dispositivos — Ring Code',
            'devices' => $devices,
        ]);
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $device = UserDevice::query()
            ->where('user_id', $user->id)
            ->where('id', $id)
            ->firstOrFail();

        $deviceId = $device->device_id;
        $device->delete();

        return redirect()
            ->route('ringcode.devices.index')
            ->with('success', "Dispositivo '{$deviceId}' desvinculado correctamente.");
    }
}
