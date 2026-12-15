<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use Illuminate\Foundation\Http\FormRequest;

class ProbarLlavePrivadaRequest extends FormRequest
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
        return [
            'llave_privada' => ['required', 'file', 'max:1024'],
            'contrasena_llave' => ['required', 'string', 'max:255'],
        ];
    }
}
