<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Foundation\Http\FormRequest;

class VerificarFirmaElectronicaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxCertKb = app(FirmaElectronicaConfigResolver::class)->maxCertSizeKb();

        return [
            'uuid' => ['nullable', 'string', 'max:128'],
            'hash_documento' => ['nullable', 'string', 'max:128'],
            'contenido' => ['nullable', 'string'],
            'firma_base64' => ['nullable', 'string'],
            'certificado_pem' => ['nullable', 'string'],
            'certificado' => ['nullable', 'file', 'max:'.$maxCertKb],
        ];
    }
}
