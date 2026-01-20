<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PragmaRX\Google2FA\Google2FA;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use App\Models\Usuario;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Crypt;

class TwoFactorController extends Controller
{

    /**
     * Permite al usuario configurar un nuevo dispositivo
     * sobrescribiendo el anterior.
     */
    public function reconfigure()
    {
        $user = Auth::user();

        // 1. Invalidamos la confirmación actual
        // Esto pone al usuario en estado "En proceso de configuración"
        $user->two_factor_confirmed_at = null;
        
        // 2. Opcional: Generamos un nuevo secreto inmediatamente
        // O dejamos que el método showSetup() lo haga.
        // Lo dejamos null para forzar uno nuevo en showSetup
        $user->two_factor_secret = null; 
        
        $user->save();

        // 3. Forzamos la bandera de sesión para que no lo saque el middleware
        // (Asumimos que como acaba de poner su password, es seguro)
        session(['2fa_verified' => true]);

        // 4. Redirigimos al asistente de configuración (El del QR)
        return redirect()->route('2fa.setup')
            ->with('status', 'Se ha iniciado la configuración de un nuevo dispositivo. El anterior dejará de funcionar.');
    }
    
    // --- PARTE 4: RECUPERACIÓN (LOST DEVICE) ---
    public function showRecoveryForm()
    {
        return view('auth.2fa.recovery-login', ['pageTitle' => 'Ingreso con Código de Recuperación']);
    }

    public function loginWithRecovery(Request $request)
    {
        $request->validate(['recovery_code' => 'required|string']);

        $user = Auth::user();
        $input = trim($request->recovery_code); // Quitamos espacios accidentales
        
        // Desencriptamos automáticamente gracias al cast 'encrypted:array'
        $codes = $user->two_factor_recovery_codes ?? [];

        // Buscamos si el código existe en el array
        if (in_array($input, $codes)) {
            
            // ELIMINAR EL CÓDIGO USADO (Quemar el cartucho)
            // array_diff crea un nuevo array sin el valor encontrado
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

    public function regenerateCodes()
    {
        $user = Auth::user();
        
        // Generar nuevos
        $newCodes = $this->generateRecoveryCodes();
        
        $user->two_factor_recovery_codes = $newCodes;
        $user->save();

        // Redirigir a la vista de "Guardar Códigos" para que los vea
        return redirect()->route('2fa.show_codes')->with('codes', $newCodes)
                         ->with('success', 'Nuevos códigos de recuperación generados. Los anteriores han sido invalidados.');
    }
    // --- PARTE 1: CONFIGURACIÓN INICIAL (SETUP) ---
    
    public function showSetup()
    {
        $user = Auth::user();
        $google2fa = new Google2FA();

        // Si ya tiene secreto pero no confirmado, lo reusamos. Si no, generamos uno nuevo.
        if (!$user->two_factor_secret) {
            $user->two_factor_secret = $google2fa->generateSecretKey();
            $user->save();
        }

        // Generar QR
        $appName = config('app.name');
        $qrCodeUrl = $google2fa->getQRCodeUrl($appName, $user->correo, $user->two_factor_secret);

        // Renderizar QR como SVG
        $renderer = new ImageRenderer(
            new RendererStyle(200),
            new SvgImageBackEnd()
        );
        $writer = new Writer($renderer);
        $qrImage = $writer->writeString($qrCodeUrl);

        return view('auth.2fa.setup', [
            'qr_image' => $qrImage,
            'secret' => $user->two_factor_secret,
            'pageTitle' => 'Configuración 2FA'
        ]);
    }

    public function enable(Request $request)
    {
        // 1. UNIFICAR LOS 6 INPUTS
        $codeString = '';
        for ($i = 0; $i < 6; $i++) {
            $codeString .= $request->input('code_' . $i);
        }

        // 2. FUSIONAR EN EL REQUEST
        // Creamos artificialmente el campo 'code' para que la validación lo encuentre
        $request->merge(['code' => $codeString]);

        // 3. VALIDACIÓN
        $request->validate([
            'code' => 'required|digits:6'
        ]);
        
        $user = Auth::user();
        $google2fa = new Google2FA();

        $valid = $google2fa->verifyKey($user->two_factor_secret, $request->code);

       if ($valid) {
            // 1. Generar Códigos de Recuperación (8 códigos de 10 caracteres)
            $codes = $this->generateRecoveryCodes();

            // 2. Guardar en BD
            // Como en el modelo pusimos 'encrypted', pasamos el array directo
            $user->update([
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => $codes 
            ]);
            
            $request->session()->put('2fa_verified', true);

            // 3. Redirigir a la vista de códigos (Pasándolos en sesión flash)
            return redirect()->route('2fa.show_codes')->with('codes', $codes);
        }

        return back()->withErrors(['code' => 'El código es incorrecto. Intenta de nuevo.']);
    }

        // Método para mostrar la pantalla final
    public function showCodes()
    {
        // Solo mostramos si vienen en la sesión (seguridad)
        if (!session('codes')) {
            return redirect()->route('administracion.index');
        }
        return view('auth.2fa.recovery', ['codes' => session('codes'), 'pageTitle' => 'Usuarios']);
    }

    // Helper Privado
    private function generateRecoveryCodes()
    {
        $count = (int) \App\Models\ConfiguracionSistema::getValor('security_2fa_codes_count', 10);
        if ($count < 3) $count = 3;
        if ($count > 20) $count = 20;
        
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = Str::random(10) . '-' . Str::random(10);
        }
        return $codes;
    }

    // --- PARTE 2: DESAFÍO DE LOGIN (CHALLENGE) ---

    public function showChallenge()
    {
        return view('auth.2fa.challenge', ['pageTitle' => 'Verificación de Doble Factor']);
    }

    public function verify(Request $request)
    {
        // 1. UNIFICAR LOS INPUTS
        // Concatenamos code_0 + code_1 ... code_5
        $codeString = '';
        for ($i = 0; $i < 6; $i++) {
            $codeString .= $request->input('code_' . $i);
        }

        // 2. FUSIONAR EN EL REQUEST
        // Creamos el campo 'code' artificialmente para que la validación funcione
        $request->merge(['code' => $codeString]);

        // 3. VALIDACIÓN ESTÁNDAR (Igual que antes)
        $request->validate([
            'code' => 'required|digits:6' // Ahora sí pasa esta regla
        ]);

        $user = Auth::user();
        $input = $request->code;

        // A. Intento con Google 2FA (6 dígitos numéricos)
        if (is_numeric($input) && strlen($input) === 6) {
            $google2fa = new Google2FA();
            if ($google2fa->verifyKey($user->two_factor_secret, $input)) {
                $request->session()->put('2fa_verified', true);
                return redirect()->intended('administracion');
            }
        }

        // B. Intento con Código de Recuperación (Cadena larga)
        // Recuperamos el array (Eloquent lo desencripta solo)
        $recoveryCodes = $user->two_factor_recovery_codes; 

        if (is_array($recoveryCodes) && in_array($input, $recoveryCodes)) {
            
            // ELIMINAR el código usado (Son de un solo uso)
            $remainingCodes = array_values(array_diff($recoveryCodes, [$input]));
            
            $user->two_factor_recovery_codes = $remainingCodes;
            $user->save();

            $request->session()->put('2fa_verified', true);
            return redirect()->intended('administracion')
                             ->with('warning', 'Ingresaste con un código de recuperación. Te quedan ' . count($remainingCodes) . '.');
        }

        return back()->withErrors(['code' => 'Código inválido o de recuperación incorrecto.']);
    }
    
    // --- PARTE 3: DESACTIVAR (Solo si no es obligatorio globalmente) ---
    public function disable()
    {
        // ... lógica de validación de config global ...
        $user = Auth::user();
        $user->two_factor_secret = null;
        $user->two_factor_confirmed_at = null;
        $user->save();
        
        session()->forget('2fa_verified');
        
        return back()->with('success', 'Doble factor desactivado.');
    }
}