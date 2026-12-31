<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RingCode\RingCodeUserResource;
use App\Jobs\RingCode\SendPasswordResetEmailJob;
use App\Jobs\RingCode\SendVerificationEmailJob;
use App\Models\Catalogo;
use App\Models\UserDevice;
use App\Models\Usuario;
use App\Services\RingCode\TemporaryCodeService;
use Database\Seeders\RingCodePermissionsSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class RingCodeAuthController extends Controller
{
    public function __construct(
        private readonly TemporaryCodeService $codeService,
    ) {}

    /**
     * POST /api/v1/auth/register
     */
    public function register(Request $request): JsonResponse
    {
        /** @var array{email: string, password: string, name: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', 'unique:usuarios,correo'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'name' => ['required', 'string', 'min:2', 'max:180'],
        ]);

        $email = strtolower(trim($validated['email']));
        [$nombres, $apellidoPaterno, $apellidoMaterno] = $this->splitName($validated['name']);
        $activoId = $this->resolveActiveStatusId();

        $user = Usuario::query()->create([
            'uuid' => (string) Str::uuid(),
            'usuario' => $this->generateUniqueUsername($email),
            'nombres' => $nombres,
            'apellido_paterno' => $apellidoPaterno,
            'apellido_materno' => $apellidoMaterno,
            'correo' => $email,
            'email_verified_at' => null,
            'password' => Hash::make($validated['password']),
            'cat_status' => $activoId,
        ]);

        // Asignar rol por defecto de Ring Code con todos los permisos de usuario final
        $this->assignDefaultAppRole($user);

        $code = $this->codeService->issueEmailVerificationCode($email);
        $rawTtl = config('ringcode.ttl.email_verification_seconds', 900);
        $ttlMinutes = max(1, (int) round((is_numeric($rawTtl) ? (int) $rawTtl : 900) / 60));

        SendVerificationEmailJob::dispatch(
            $email,
            $user->firmaActorNombre(),
            $code,
            $ttlMinutes
        );

        return response()->json([
            'message' => 'Cuenta creada. Revisa tu correo para verificar tu cuenta.',
            'user' => RingCodeUserResource::make($user)->resolve($request),
        ], 201);
    }

    /**
     * POST /api/v1/auth/verify-email
     */
    public function verifyEmail(Request $request): JsonResponse
    {
        /** @var array{email: string, code: string, device_id: string, fcm_token?: string|null, platform?: string|null} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'device_id' => ['required', 'string', 'max:191'],
            'fcm_token' => ['nullable', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = Usuario::query()->where('correo', $email)->first();

        if (! $user instanceof Usuario) {
            return response()->json([
                'message' => 'Código de verificación inválido o expirado.',
            ], 422);
        }

        if (! $this->codeService->verifyEmailVerificationCode($email, $validated['code'])) {
            return response()->json([
                'message' => 'Código de verificación inválido o expirado.',
            ], 422);
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if ($user->roles()->count() === 0) {
            $this->assignDefaultAppRole($user);
        }

        $this->upsertDevice(
            $user,
            $validated['device_id'],
            $validated['fcm_token'] ?? null,
            $validated['platform'] ?? 'android'
        );

        $accessToken = $this->issueSanctumToken($user, $validated['device_id']);

        return response()->json([
            'message' => 'Correo verificado correctamente.',
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'user' => RingCodeUserResource::make($user)->resolve($request),
        ], 200);
    }

    /**
     * POST /api/v1/auth/resend-verification
     */
    public function resendVerification(Request $request): JsonResponse
    {
        /** @var array{email: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = Usuario::query()->where('correo', $email)->first();

        if ($user instanceof Usuario && $user->email_verified_at === null) {
            $code = $this->codeService->issueEmailVerificationCode($email);
            $rawTtl = config('ringcode.ttl.email_verification_seconds', 900);
        $ttlMinutes = max(1, (int) round((is_numeric($rawTtl) ? (int) $rawTtl : 900) / 60));

            SendVerificationEmailJob::dispatch(
                $email,
                $user->firmaActorNombre(),
                $code,
                $ttlMinutes
            );
        }

        return response()->json([
            'message' => 'Si el correo está pendiente de verificación, se ha enviado un nuevo código.',
        ], 200);
    }

    /**
     * POST /api/v1/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        /** @var array{email: string, password: string, device_id: string, fcm_token?: string|null, platform?: string|null} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'device_id' => ['required', 'string', 'max:191'],
            'fcm_token' => ['nullable', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = Usuario::query()->where('correo', $email)->first();

        if (! $user instanceof Usuario || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Credenciales inválidas.',
            ], 401);
        }

        if ($user->email_verified_at === null) {
            return response()->json([
                'message' => 'Debes verificar tu correo electrónico antes de iniciar sesión.',
                'error' => 'email_not_verified',
            ], 403);
        }

        if (! $this->isUserActive($user)) {
            return response()->json([
                'message' => 'Tu cuenta no se encuentra activa.',
                'error' => 'account_inactive',
            ], 403);
        }

        if ($user->roles()->count() === 0) {
            $this->assignDefaultAppRole($user);
        }

        $this->upsertDevice(
            $user,
            $validated['device_id'],
            $validated['fcm_token'] ?? null,
            $validated['platform'] ?? 'android'
        );

        $accessToken = $this->issueSanctumToken($user, $validated['device_id']);

        return response()->json([
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'user' => RingCodeUserResource::make($user)->resolve($request),
        ], 200);
    }

    /**
     * POST /api/v1/auth/forgot-password
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        /** @var array{email: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = Usuario::query()->where('correo', $email)->first();

        if ($user instanceof Usuario) {
            $code = $this->codeService->issuePasswordResetCode($email);
            $rawResetTtl = config('ringcode.ttl.password_reset_seconds', 900);
            $ttlMinutes = max(1, (int) round((is_numeric($rawResetTtl) ? (int) $rawResetTtl : 900) / 60));

            SendPasswordResetEmailJob::dispatch(
                $email,
                $user->firmaActorNombre(),
                $code,
                $ttlMinutes
            );
        }

        return response()->json([
            'message' => 'Si el correo existe en el sistema, recibirás un código de recuperación.',
        ], 200);
    }

    /**
     * POST /api/v1/auth/reset-password
     */
    public function resetPassword(Request $request): JsonResponse
    {
        /** @var array{email: string, code: string, password: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = Usuario::query()->where('correo', $email)->first();

        if (! $user instanceof Usuario || ! $this->codeService->verifyPasswordResetCode($email, $validated['code'])) {
            return response()->json([
                'message' => 'Código de recuperación inválido o expirado.',
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_changed_at' => now(),
            'must_change_password' => false,
        ])->save();

        // Revocar sesiones activas tras restablecimiento de contraseña
        $user->tokens()->delete();

        return response()->json([
            'message' => 'Contraseña restablecida correctamente.',
        ], 200);
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): Response
    {
        /** @var Usuario $user */
        $user = $request->user();

        /** @var PersonalAccessToken $token */
        $token = $user->currentAccessToken();
        $deviceId = $request->filled('device_id')
            ? trim($request->string('device_id')->toString())
            : $token->name;

        if ($deviceId !== '') {
            UserDevice::query()
                ->where('user_id', $user->id)
                ->where('device_id', $deviceId)
                ->update(['fcm_token' => null]);
        }

        $token->delete();

        return response()->noContent();
    }

    /**
     * PUT /api/v1/user/fcm-token
     */
    public function updateFcmToken(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        /** @var array{device_id: string, fcm_token: string, platform?: string|null} $validated */
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'fcm_token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        $device = $this->upsertDevice(
            $user,
            $validated['device_id'],
            $validated['fcm_token'],
            $validated['platform'] ?? 'android'
        );

        return response()->json([
            'message' => 'Token FCM actualizado correctamente.',
            'device' => [
                'device_id' => $device->device_id,
                'platform' => $device->platform,
                'last_active_at' => $device->last_active_at?->toIso8601String(),
            ],
        ], 200);
    }

    /**
     * GET /api/v1/user/profile
     */
    public function profile(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json(
            RingCodeUserResource::make($user)->resolve($request),
            200
        );
    }

    private function assignDefaultAppRole(Usuario $user): void
    {
        $role = RingCodePermissionsSeeder::ensureDefaultRole();
        $user->roles()->syncWithoutDetaching([$role->id]);
        $user->unsetRelation('roles');
    }

    private function upsertDevice(Usuario $user, string $deviceId, ?string $fcmToken, string $platform): UserDevice
    {
        return UserDevice::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'device_id' => $deviceId,
            ],
            [
                'fcm_token' => $this->normalizeFcmToken($fcmToken),
                'platform' => $platform,
                'last_active_at' => now(),
            ]
        );
    }

    private function normalizeFcmToken(?string $fcmToken): ?string
    {
        if ($fcmToken === null) {
            return null;
        }

        $trimmed = trim($fcmToken);
        if ($trimmed === '' || strtolower($trimmed) === 'pending_fcm_token') {
            return null;
        }

        return $trimmed;
    }

    private function issueSanctumToken(Usuario $user, string $deviceId): string
    {
        $user->tokens()->where('name', $deviceId)->delete();

        $expirationMinutes = config('sanctum.expiration');
        $expiresAt = is_numeric($expirationMinutes)
            ? now()->addMinutes((int) $expirationMinutes)
            : null;

        return $user->createToken($deviceId, ['api:access'], $expiresAt)->plainTextToken;
    }

    private function isUserActive(Usuario $user): bool
    {
        $activeId = Catalogo::query()->where('catalogo', 'USR_ACTIVO')->value('id');
        if (! is_numeric($activeId)) {
            return true;
        }

        return (int) $user->cat_status === (int) $activeId;
    }

    private function resolveActiveStatusId(): int
    {
        $catalogo = Catalogo::query()->firstOrCreate(
            ['catalogo' => 'USR_ACTIVO'],
            ['etiqueta' => 'Activo', 'activo' => 'true', 'orden' => 1]
        );

        return (int) $catalogo->id;
    }

    /**
     * @return array{0: string, 1: string, 2: string|null}
     */
    private function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        $nombres = $parts[0] ?? trim($fullName);
        $apellidoPaterno = $parts[1] ?? '';
        $apellidoMaterno = count($parts) > 2 ? implode(' ', array_slice($parts, 2)) : null;

        return [$nombres, $apellidoPaterno, $apellidoMaterno];
    }

    private function generateUniqueUsername(string $email): string
    {
        $local = Str::before($email, '@');
        $base = Str::slug($local, '.');
        if ($base === '') {
            $base = 'user';
        }
        $base = substr($base, 0, 40);

        $candidate = $base;
        $suffix = 1;
        while (Usuario::query()->withTrashed()->where('usuario', $candidate)->exists()) {
            $candidate = $base.'.'.Str::lower(Str::random(4)).$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
