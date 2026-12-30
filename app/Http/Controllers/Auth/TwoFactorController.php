<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use PragmaRX\Google2FA\Google2FA;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use App\Models\Usuario;
use Illuminate\Support\Str;

class TwoFactorController extends Controller
{
    /**
     * Permite al usuario configurar un nuevo dispositivo.
     * @return RedirectResponse
     */
    public function reconfigure(): RedirectResponse
    {
        /** @var Usuario $user */
        $user = Auth::user();

        // 1. Invalidamos la confirmación actual
        $user->two_factor_confirmed_at = null;
        
        // 2. Forzamos uno nuevo en showSetup
        $user->two_factor_secret = null; 
        
        $user->save();

        // 3. Forzamos la bandera de sesión
        session(['2fa_verified' => true]);

        // 4. Redirigimos al asistente
        return redirect()->route('2fa.setup')
            ->with('status', 'Se ha iniciado la configuración de un nuevo dispositivo. El anterior dejará de funcionar.');
    }
    
    // --- PARTE 4: RECUPERACIÓN (LOST DEVICE) ---

    /**
     * @return View
     */
    public function showRecoveryForm(): View
    {
        return view('auth.2fa.recovery-login', ['pageTitle' => 'Ingreso con Código de Recuperación']);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function loginWithRecovery(Request $request): RedirectResponse
    {
        $request->validate(['recovery_code' => 'required|string']);

        /** @var Usuario $user */
        $user = Auth::user();
        
        // CORRECCIÓN NIVEL 9:
        $rawCode = $request->input('recovery_code');
        $input = is_string($rawCode) ? trim($rawCode) : '';
        
        /** @var array<int, string> $codes */
        $codes = $user->two_factor_recovery_codes ?? [];

        // Buscamos si el código existe en el array
        if (in_array($input, $codes)) {
            
            // ELIMINAR EL CÓDIGO USADO
            $remainingCodes = array_values(array_diff($codes, [$input]));

            $user->two_factor_recovery_codes = $remainingCodes;
            $user->save();

            // Aprobar sesión
            $request->session()->put('2fa_verified', true);

            return redirect()->intended('administracion')
                             ->with('warning', 'Has usado un código de recuperación. Te quedan ' . count($remainingCodes) . ' códigos.');
        }

        return back()->withErrors(['recovery_code' => 'El código de recuperación es inválido o ya fue usado.']);
    }

    // --- PARTE 5: REGENERACIÓN (PERFIL) ---

    /**
     * @return RedirectResponse
     */
    public function regenerateCodes(): RedirectResponse
    {
        /** @var Usuario $user */
        $user = Auth::user();
        
        // Generar nuevos
        $newCodes = $this->generateRecoveryCodes();
        
        $user->two_factor_recovery_codes = $newCodes;
        $user->save();

        return redirect()->route('2fa.show_codes')->with('codes', $newCodes)
                         ->with('success', 'Nuevos códigos de recuperación generados. Los anteriores han sido invalidados.');
    }

    // --- PARTE 1: CONFIGURACIÓN INICIAL (SETUP) ---
    
    /**
     * @return View
     */
    public function showSetup(): View
    {
        /** @var Usuario $user */
        $user = Auth::user();
        $google2fa = new Google2FA();

        if (!$user->two_factor_secret) {
            $user->two_factor_secret = $google2fa->generateSecretKey();
            $user->save();
        }

        $confName = config('app.name');
        $appName = is_string($confName) ? $confName : 'Laravel App';

        $secret = (string) $user->two_factor_secret;

        $qrCodeUrl = $google2fa->getQRCodeUrl(
            $appName, 
            (string) $user->correo, 
            $secret
        );

        $renderer = new ImageRenderer(
            new RendererStyle(200),
            new SvgImageBackEnd()
        );
        $writer = new Writer($renderer);
        $qrImage = $writer->writeString($qrCodeUrl);

        return view('auth.2fa.setup', [
            'qr_image' => $qrImage,
            'secret' => $secret,
            'pageTitle' => 'Configuración 2FA'
        ]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function enable(Request $request): RedirectResponse
    {
        $codeString = '';
        for ($i = 0; $i < 6; $i++) {
            $digit = $request->input('code_' . $i);
            $codeString .= is_scalar($digit) ? (string) $digit : '';
        }

        $request->merge(['code' => $codeString]);

        $request->validate([
            'code' => 'required|digits:6'
        ]);
        
        /** @var Usuario $user */
        $user = Auth::user();
        $google2fa = new Google2FA();

        $secret = is_string($user->two_factor_secret) ? $user->two_factor_secret : '';
        $rawCode = $request->input('code');
        $code = is_string($rawCode) ? $rawCode : '';

        $valid = $google2fa->verifyKey($secret, $code);

       if ($valid) {
            $codes = $this->generateRecoveryCodes();

            $user->update([
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => $codes 
            ]);
            
            $request->session()->put('2fa_verified', true);

            return redirect()->route('2fa.show_codes')->with('codes', $codes);
        }

        return back()->withErrors(['code' => 'El código es incorrecto. Intenta de nuevo.']);
    }

    /**
     * Método para mostrar la pantalla final.
     * Retorna View si todo bien, RedirectResponse si no hay códigos en sesión.
     * @return View|RedirectResponse
     */
    public function showCodes(): View|RedirectResponse
    {
        if (!session('codes')) {
            return redirect()->route('administracion.index');
        }
        return view('auth.2fa.recovery', ['codes' => session('codes'), 'pageTitle' => 'Usuarios']);
    }

    /**
     * Helper Privado.
     * @return array<int, string>
     */
    private function generateRecoveryCodes(): array
    {
        $val = \App\Models\ConfiguracionSistema::getValor('security_2fa_codes_count', 10);
        $count = is_numeric($val) ? (int) $val : 10;

        if ($count < 3) $count = 3;
        if ($count > 20) $count = 20;
        
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = Str::random(10) . '-' . Str::random(10);
        }
        return $codes;
    }

    // --- PARTE 2: DESAFÍO DE LOGIN (CHALLENGE) ---

    /**
     * @return View
     */
    public function showChallenge(): View
    {
        return view('auth.2fa.challenge', ['pageTitle' => 'Verificación de Doble Factor']);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function verify(Request $request): RedirectResponse
    {
        $codeString = '';
        for ($i = 0; $i < 6; $i++) {
            // CORRECCIÓN NIVEL 9: is_scalar antes de concatenar (.=)
            $digit = $request->input('code_' . $i);
            $codeString .= is_scalar($digit) ? (string) $digit : '';
        }

        $request->merge(['code' => $codeString]);

        $request->validate([
            'code' => 'required|digits:6'
        ]);

        /** @var Usuario $user */
        $user = Auth::user();
        
        $rawCode = $request->code; // O $request->input('code')
        $input = is_string($rawCode) ? $rawCode : '';

        // A. Intento con Google 2FA
        if (is_numeric($input) && strlen($input) === 6) {
            $google2fa = new Google2FA();
            // Validamos que secret no sea null antes de verificar
            if ($user->two_factor_secret && $google2fa->verifyKey((string) $user->two_factor_secret, $input)) {
                $request->session()->put('2fa_verified', true);
                return redirect()->intended('administracion');
            }
        }

        // B. Intento con Código de Recuperación
        /** @var array<int, string> $recoveryCodes */
        $recoveryCodes = $user->two_factor_recovery_codes ?? []; 

        if (in_array($input, $recoveryCodes)) {
            
            $remainingCodes = array_values(array_diff($recoveryCodes, [$input]));
            
            $user->two_factor_recovery_codes = $remainingCodes;
            $user->save();

            $request->session()->put('2fa_verified', true);
            return redirect()->intended('administracion')
                             ->with('warning', 'Ingresaste con un código de recuperación. Te quedan ' . count($remainingCodes) . '.');
        }

        return back()->withErrors(['code' => 'Código inválido o de recuperación incorrecto.']);
    }
    
    /**
     * @return RedirectResponse
     */
    public function disable(): RedirectResponse
    {
        /** @var Usuario $user */
        $user = Auth::user();
        $user->two_factor_secret = null;
        $user->two_factor_confirmed_at = null;
        $user->save();
        
        session()->forget('2fa_verified');
        
        return back()->with('success', 'Doble factor desactivado.');
    }
}