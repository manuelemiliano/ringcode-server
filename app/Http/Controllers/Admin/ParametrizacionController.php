<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Rules\ValidLoginCoverFile;
use App\Rules\ValidLogoFile;
use App\Services\Branding\LoginCoverService;
use App\Services\Branding\LogoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Parametrización: características visuales del sistema configurables desde la UI.
 * Entradas: logotipos del menú lateral y portada de la pantalla de login (tema claro y oscuro).
 */
class ParametrizacionController extends Controller
{
    public function __construct(
        private readonly LogoService $logos,
        private readonly LoginCoverService $loginCovers,
    ) {}

    /**
     * Formulario de logotipos.
     */
    public function logos(): View
    {
        $slots = [];

        foreach ($this->logos->slots() as $slot => $spec) {
            $slots[$slot] = $spec + [
                'url' => $this->logos->url($slot),
                'default_url' => asset($this->logos->defaultPath($slot)),
                'is_custom' => $this->logos->isCustom($slot),
            ];
        }

        /** @var list<string> $formats */
        $formats = config('branding.formats', ['svg', 'png', 'webp']);

        return view('admin.parametrizacion.logos', [
            'pageTitle' => 'Parametrización · Logotipos',
            'slots' => $slots,
            'formats' => $formats,
            'maxKb' => $this->maxKb(),
        ]);
    }

    /**
     * Reemplaza el logotipo indicado.
     */
    public function updateLogo(Request $request, string $slot): RedirectResponse
    {
        abort_unless($this->logos->exists($slot), 404);

        $spec = $this->logos->spec($slot);
        /** @var list<string> $formats */
        $formats = config('branding.formats', ['svg', 'png', 'webp']);
        $maxKb = $this->maxKb();
        $label = is_string($spec['label'] ?? null) ? $spec['label'] : 'logotipo';

        $request->validate([
            'logo' => [
                'required',
                'file',
                'max:'.$maxKb,
                'extensions:'.implode(',', $formats),
                new ValidLogoFile($spec),
            ],
        ], [
            'logo.required' => 'Seleccione el archivo del '.mb_strtolower($label).'.',
            'logo.max' => 'El archivo no debe pesar más de '.$maxKb.' KB.',
            'logo.extensions' => 'Formato no admitido. Use: '.strtoupper(implode(', ', $formats)).' (se recomienda SVG).',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('logo');
        $this->logos->store($slot, $file);

        return redirect()
            ->route('admin.parametrizacion.logos.index')
            ->with('success', $label.' actualizado correctamente.');
    }

    /**
     * Restablece el logotipo de fábrica.
     */
    public function resetLogo(string $slot): RedirectResponse
    {
        abort_unless($this->logos->exists($slot), 404);

        $this->logos->reset($slot);
        $label = $this->logos->spec($slot)['label'] ?? 'Logotipo';

        return redirect()
            ->route('admin.parametrizacion.logos.index')
            ->with('success', (is_string($label) ? $label : 'Logotipo').' restablecido al diseño original.');
    }

    /**
     * Formulario de imagen de portada del login.
     */
    public function loginCover(): View
    {
        $slots = [];

        foreach ($this->loginCovers->slots() as $slot => $spec) {
            $slots[$slot] = $spec + [
                'url' => $this->loginCovers->url($slot),
                'default_url' => asset($this->loginCovers->defaultPath($slot)),
                'is_custom' => $this->loginCovers->isCustom($slot),
            ];
        }

        /** @var list<string> $formats */
        $formats = config('branding.login_cover.formats', ['webp', 'jpg', 'jpeg', 'png']);
        $preferredFormat = config('branding.login_cover.preferred_format', 'webp');

        return view('admin.parametrizacion.login-cover', [
            'pageTitle' => 'Parametrización · Imagen de login',
            'slots' => $slots,
            'formats' => $formats,
            'preferredFormat' => is_string($preferredFormat) ? $preferredFormat : 'webp',
            'maxKb' => $this->loginCoverMaxKb(),
        ]);
    }

    /**
     * Reemplaza la imagen de portada del login indicada.
     */
    public function updateLoginCover(Request $request, string $slot): RedirectResponse
    {
        abort_unless($this->loginCovers->exists($slot), 404);

        $spec = $this->loginCovers->spec($slot);
        /** @var list<string> $formats */
        $formats = config('branding.login_cover.formats', ['webp', 'jpg', 'jpeg', 'png']);
        $maxKb = $this->loginCoverMaxKb();
        $label = is_string($spec['label'] ?? null) ? $spec['label'] : 'imagen de login';

        $request->validate([
            'cover' => [
                'required',
                'file',
                'max:'.$maxKb,
                'extensions:'.implode(',', $formats),
                new ValidLoginCoverFile($spec),
            ],
        ], [
            'cover.required' => 'Seleccione el archivo de la '.mb_strtolower($label).'.',
            'cover.max' => 'El archivo no debe pesar más de '.$maxKb.' KB.',
            'cover.extensions' => 'Formato no admitido. Use: '.strtoupper(implode(', ', $formats)).' (se recomienda WebP).',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('cover');
        $this->loginCovers->store($slot, $file);

        return redirect()
            ->route('admin.parametrizacion.login-cover.index')
            ->with('success', $label.' actualizada correctamente.');
    }

    /**
     * Restablece la imagen de portada del login de fábrica.
     */
    public function resetLoginCover(string $slot): RedirectResponse
    {
        abort_unless($this->loginCovers->exists($slot), 404);

        $this->loginCovers->reset($slot);
        $label = $this->loginCovers->spec($slot)['label'] ?? 'Imagen de login';

        return redirect()
            ->route('admin.parametrizacion.login-cover.index')
            ->with('success', (is_string($label) ? $label : 'Imagen de login').' restablecida al diseño original.');
    }

    private function maxKb(): int
    {
        $maxKb = config('branding.max_kb', 512);

        return is_numeric($maxKb) ? (int) $maxKb : 512;
    }

    private function loginCoverMaxKb(): int
    {
        $maxKb = config('branding.login_cover.max_kb', 2048);

        return is_numeric($maxKb) ? (int) $maxKb : 2048;
    }
}
