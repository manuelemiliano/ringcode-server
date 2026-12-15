<?php

declare(strict_types=1);

namespace App\Http\Requests\FirmaElectronica;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Services\FirmaElectronica\FirmaElectronicaManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActualizarConfiguracionFirmaRequest extends FormRequest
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
        $driverKeys = array_keys(app(FirmaElectronicaManager::class)->availableDrivers());

        return [
            'firma_electronica_enabled' => ['nullable', 'boolean'],
            'firma_electronica_driver' => ['required', 'string', Rule::in($driverKeys)],
            'firma_electronica_default_algorithm' => ['required', 'string', Rule::in(AlgoritmoFirma::values())],
            'firma_electronica_allowed_algorithms' => ['nullable', 'array'],
            'firma_electronica_allowed_algorithms.*' => ['string', Rule::in(AlgoritmoFirma::values())],
            'firma_electronica_allow_server_side_mode' => ['nullable', 'boolean'],
            'firma_electronica_allow_client_side_mode' => ['nullable', 'boolean'],
            'firma_electronica_certificado_alerta_vencimiento_dias' => ['required', 'integer', 'min:0', 'max:365'],

            'firma_electronica_verify_ca_chain' => ['nullable', 'boolean'],
            'firma_electronica_revocation_enabled' => ['nullable', 'boolean'],
            'firma_electronica_revocation_driver' => ['nullable', 'string', Rule::in(['null', 'http_ocsp_crl'])],
            'firma_electronica_ocsp_url' => ['nullable', 'url', 'max:500'],
            'firma_electronica_crl_url' => ['nullable', 'url', 'max:500'],
            'firma_electronica_ca_api_token' => ['nullable', 'string', 'max:1000'],
            'clear_ca_api_token' => ['nullable', 'boolean'],
            'firma_electronica_revocation_fail_open' => ['nullable', 'boolean'],
            'firma_electronica_revocation_timeout_seconds' => ['required', 'integer', 'min:1', 'max:120'],
            'firma_electronica_revocation_cache_ttl_seconds' => ['required', 'integer', 'min:0', 'max:86400'],

            'firma_electronica_timestamp_enabled' => ['nullable', 'boolean'],
            'firma_electronica_timestamp_required' => ['nullable', 'boolean'],
            'firma_electronica_timestamp_driver' => ['nullable', 'string', Rule::in(['null', 'rfc3161_http'])],
            'firma_electronica_tsa_url' => ['nullable', 'url', 'max:500'],
            'firma_electronica_tsa_username' => ['nullable', 'string', 'max:255'],
            'firma_electronica_tsa_password' => ['nullable', 'string', 'max:1000'],
            'clear_tsa_password' => ['nullable', 'boolean'],
            'firma_electronica_timestamp_timeout_seconds' => ['required', 'integer', 'min:1', 'max:120'],

            'firma_electronica_require_rfc_match' => ['nullable', 'boolean'],
            'firma_electronica_require_curp_match' => ['nullable', 'boolean'],
            'firma_electronica_store_user_certificates' => ['nullable', 'boolean'],
            'firma_electronica_store_timestamp_tokens' => ['nullable', 'boolean'],
        ];
    }
}
