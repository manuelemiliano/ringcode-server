<?php

declare(strict_types=1);

namespace App\Services\Sso;

use App\Models\SsoSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Servicio unificado de Single Logout (SLO) para aplicativos cliente (AUTH_MODE=remote).
 *
 * Compartido entre AuthController::logout() y SsoClientController::logout().
 * Debe invocarse únicamente cuando config('sso.mode') === 'remote'.
 */
class SsoClientLogoutService
{
    public function logout(Request $request, string $defaultType = 'global'): RedirectResponse
    {
        $rawType = $request->input('type', $defaultType);
        $logoutType = is_string($rawType) && $rawType !== '' ? $rawType : $defaultType;
        $isLocalOnly = $logoutType === 'local' || $request->boolean('local_only');

        // Capturar metadatos SSO antes de invalidar la sesión
        $rawToken = $request->session()->get('sso_access_token');
        $token = is_string($rawToken) && $rawToken !== '' ? $rawToken : null;

        $ssoSessionId = $request->session()->get('sso_session_id');

        $rawIdToken = $request->session()->get('sso_id_token');
        $idToken = is_string($rawIdToken) && $rawIdToken !== '' ? $rawIdToken : null;

        $rawBaseUrl = config('sso.base_url');
        $baseUrl = is_string($rawBaseUrl) ? rtrim($rawBaseUrl, '/') : '';

        $rawReason = $request->input('reason');
        $defaultLocalReason = $request->boolean('local_only') ? 'session_terminated' : 'logout_local';
        $reason = is_string($rawReason) && $rawReason !== ''
            ? $rawReason
            : ($isLocalOnly ? $defaultLocalReason : 'logout_global');

        // Cerrar la SsoSession en BD (y agregar JTI a blacklist Redis local de forma tolerante a fallos)
        if (is_int($ssoSessionId) || (is_string($ssoSessionId) && $ssoSessionId !== '')) {
            $ssoSession = SsoSession::find($ssoSessionId);

            if ($ssoSession instanceof SsoSession) {
                if ($idToken === null && is_string($ssoSession->id_token) && $ssoSession->id_token !== '') {
                    $idToken = $ssoSession->id_token;
                }

                $ssoSession->cerrar($reason);
            } else {
                SsoSession::where('id', $ssoSessionId)->update([
                    'activa' => false,
                    'cerrada_razon' => $reason,
                    'cerrada_at' => now(),
                ]);
            }
        }

        // Notificar logout global al servidor SSO solo cuando no sea cierre local/expulsión remota
        if (! $isLocalOnly && $token !== null && $baseUrl !== '') {
            try {
                $resp = Http::withToken($token)
                    ->timeout(5)
                    ->post($baseUrl . '/sso/logout', [
                        'type' => 'global',
                    ]);

                Log::info('SSO logout response', [
                    'status' => $resp->status(),
                    'body' => $resp->body(),
                ]);
            } catch (\Throwable $e) {
                Log::error('SSO logout http error', [
                    'error' => $e->getMessage(),
                    'class' => get_class($e),
                ]);
            }
        }

        // Limpiar metadatos SSO, cerrar autenticación local e invalidar sesión
        $request->session()->forget([
            'sso_access_token',
            'sso_token_expires',
            'sso_session_id',
            'sso_id_token',
            'sso_user',
            'sso_oauth_state',
            'sso_pkce_verifier',
            'sso_oidc_nonce',
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // En cierre local o expulsión remota, mostrar vista neutra sin bucle hacia /login -> sso.client.login
        if ($isLocalOnly) {
            $message = ($reason === 'session_terminated' || $request->boolean('local_only'))
                ? 'Su sesión ha sido cerrada remotamente por un administrador.'
                : 'Tu sesión en este aplicativo se cerró correctamente.';

            return redirect()->route('sso.client.logged_out')->with('status', $message);
        }

        // Logout global: redirigir el navegador al endpoint de cierre de sesión del servidor SSO
        if ($baseUrl !== '') {
            $rawEndSessionPath = config('sso.end_session_path', '/sso/signout');
            $configuredPath = is_string($rawEndSessionPath) && trim($rawEndSessionPath) !== ''
                ? trim($rawEndSessionPath)
                : '/sso/signout';
            $endSessionPath = '/' . ltrim($configuredPath, '/');

            if ($endSessionPath === '/sso/end-session' || str_ends_with($endSessionPath, '/end-session')) {
                $query = [
                    'post_logout_redirect_uri' => route('sso.client.logged_out'),
                ];

                if ($idToken !== null) {
                    $query['id_token_hint'] = $idToken;
                }

                $logoutUrl = $baseUrl . $endSessionPath . '?' . http_build_query($query);
            } else {
                $logoutUrl = $baseUrl . $endSessionPath . '?redirect=' . urlencode(url('/'));
            }

            return redirect()->away($logoutUrl);
        }

        return redirect()->route('sso.client.logged_out');
    }
}
