<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Foundation\Http\FormRequest;

class CargarCertificadoUsuarioRequest extends FormRequest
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
            'certificado' => ['required', 'file', 'max:'.$maxKb],
            'alias' => ['nullable', 'string', 'max:120'],
            'es_predeterminado' => ['nullable', 'boolean'],
        ];
    }
}
