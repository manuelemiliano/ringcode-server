<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use App\Models\Usuario;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Foundation\Http\FormRequest;

class CargarCertificadoUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rfc = $this->input('rfc');
        if (is_string($rfc)) {
            $normalized = strtoupper(trim($rfc));
            $this->merge([
                'rfc' => $normalized !== '' ? $normalized : null,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $config = app(FirmaElectronicaConfigResolver::class);
        $maxKb = $config->maxCertSizeKb();
        $user = $this->user();
        $usuarioSinRfc = $user instanceof Usuario && $user->firmaActorRfc() === null;
        $rfcRequired = ($config->requireRfcMatch() && $usuarioSinRfc) ? 'required' : 'nullable';

        return [
            'certificado' => ['required', 'file', 'max:'.$maxKb],
            'rfc' => [$rfcRequired, 'string', 'min:12', 'max:13', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u'],
            'alias' => ['nullable', 'string', 'max:120'],
            'es_predeterminado' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rfc.required' => 'Debes capturar tu RFC para registrarlo en tu perfil y validar el certificado.',
            'rfc.min' => 'El RFC debe tener al menos 12 caracteres.',
            'rfc.max' => 'El RFC no debe exceder 13 caracteres.',
            'rfc.regex' => 'El RFC debe tener un formato válido de 12 o 13 caracteres (ej. VECJ880326XXX).',
        ];
    }
}
