<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Foundation\Http\FormRequest;

class PrevisualizarCertificadoRequest extends FormRequest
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
        $maxKb = app(FirmaElectronicaConfigResolver::class)->maxCertSizeKb();

        return [
            'certificado' => ['required_without:certificado_base64', 'nullable', 'file', 'max:'.$maxKb],
            'certificado_base64' => ['required_without:certificado', 'nullable', 'string'],
        ];
    }
}
