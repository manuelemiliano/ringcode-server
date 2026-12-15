<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EjecutarFirmaElectronicaRequest extends FormRequest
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
            'contexto' => ['required', 'string', 'max:100'],
            'firmable_type' => ['nullable', 'string', 'max:191'],
            'firmable_id' => ['nullable', 'string', 'max:64'],
            'cadena_original' => ['nullable', 'string'],
            'contenido_documento' => ['nullable', 'string'],
            'modo' => ['nullable', 'string', Rule::in(ModoFirmaElectronica::values())],
            'algoritmo' => ['nullable', 'string', Rule::in(AlgoritmoFirma::values())],
            'certificado_usuario_uuid' => ['nullable', 'uuid'],
            'certificado' => ['nullable', 'file', 'max:'.$maxCertKb],
            'certificado_base64' => ['nullable', 'string'],
            'llave_privada' => ['nullable', 'file', 'max:1024'],
            'llave_base64' => ['nullable', 'string'],
            'contrasena_llave' => ['nullable', 'string', 'max:255'],
            'firma_base64' => ['nullable', 'string'],
            'metadatos' => ['nullable', 'array'],
        ];
    }
}
