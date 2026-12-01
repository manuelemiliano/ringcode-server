<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Rules\ValidLogoFile;
use App\Services\Branding\LogoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Parametrización: características visuales del sistema configurables desde la UI.
 * Primera entrada: logotipos del menú lateral (tema claro y oscuro).
 */
class ParametrizacionController extends Controller
{
    public function __construct(private readonly LogoService $logos) {}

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

    private function maxKb(): int
    {
        $maxKb = config('branding.max_kb', 512);

        return is_numeric($maxKb) ? (int) $maxKb : 512;
    }
}
