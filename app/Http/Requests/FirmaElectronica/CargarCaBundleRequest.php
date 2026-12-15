<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Foundation\Http\FormRequest;

class CargarCaBundleRequest extends FormRequest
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
        $maxKb = app(FirmaElectronicaConfigResolver::class)->maxCaBundleSizeKb();

        return [
            'ca_bundle' => ['required', 'file', 'max:'.$maxKb],
        ];
    }
}
