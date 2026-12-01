<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Models\AuditPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normaliza listas de campos provenientes de tags/chips o texto separado por comas antes de validar.
     */
    protected function prepareForValidation(): void
    {
        $scopeType = is_string($this->input('scope_type')) ? trim($this->input('scope_type')) : '';

        $permissionSlug = $scopeType === AuditPolicyScope::Permission->value
            ? $this->normalizeNullableString($this->input('permission_slug'))
            : null;
        $module = $scopeType === AuditPolicyScope::Module->value
            ? $this->normalizeNullableString($this->input('module'))
            : null;
        $eventKey = $scopeType === AuditPolicyScope::Event->value
            ? $this->normalizeNullableString($this->input('event_key'))
            : null;

        $this->merge([
            'permission_slug' => $permissionSlug,
            'module' => $module,
            'event_key' => $eventKey,
            'is_active' => $this->boolean('is_active'),
            'is_auditable' => $this->boolean('is_auditable'),
            'inherit_global_pii' => $this->boolean('inherit_global_pii'),
            'legal_hold_default' => $this->boolean('legal_hold_default'),
            'allowlist' => $this->normalizeFieldList($this->input('allowlist')),
            'denylist' => $this->normalizeFieldList($this->input('denylist')),
            'masked_fields' => $this->normalizeFieldList($this->input('masked_fields')),
            'retention_days' => $this->input('retention_days') === '' ? null : $this->input('retention_days'),
            'priority' => $this->input('priority') === '' || $this->input('priority') === null ? 0 : $this->input('priority'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $routePolicy = $this->route('policy');
        $ignoreId = $routePolicy instanceof AuditPolicy ? $routePolicy->id : null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'scope_type' => ['required', 'string', Rule::in(AuditPolicyScope::values())],
            'permission_slug' => [
                'nullable',
                'string',
                'max:150',
                'required_if:scope_type,' . AuditPolicyScope::Permission->value,
                Rule::unique('audit_policies', 'permission_slug')->ignore($ignoreId),
            ],
            'module' => [
                'nullable',
                'string',
                'max:120',
                'required_if:scope_type,' . AuditPolicyScope::Module->value,
                Rule::unique('audit_policies', 'module')->ignore($ignoreId),
            ],
            'event_key' => [
                'nullable',
                'string',
                'max:150',
                'required_if:scope_type,' . AuditPolicyScope::Event->value,
                Rule::unique('audit_policies', 'event_key')->ignore($ignoreId),
            ],
            'is_active' => ['boolean'],
            'is_auditable' => ['boolean'],
            'capture_mode' => ['required', 'string', Rule::in(AuditCaptureMode::values())],
            'allowlist' => ['nullable', 'array'],
            'allowlist.*' => ['string', 'max:120'],
            'denylist' => ['nullable', 'array'],
            'denylist.*' => ['string', 'max:120'],
            'masked_fields' => ['nullable', 'array'],
            'masked_fields.*' => ['string', 'max:120'],
            'inherit_global_pii' => ['boolean'],
            'sampling_rate' => ['required', 'integer', 'min:1', 'max:100'],
            'retention_days' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'legal_hold_default' => ['boolean'],
            'priority' => ['integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'permission_slug.required_if' => 'Debes seleccionar un permiso RBAC para este alcance.',
            'permission_slug.unique' => 'Ya existe una política configurada para ese permiso.',
            'module.required_if' => 'Debes indicar un módulo para este alcance.',
            'module.unique' => 'Ya existe una política configurada para ese módulo.',
            'event_key.required_if' => 'Debes especificar una clave de evento (ej. auditar:intento_login).',
            'event_key.unique' => 'Ya existe una política configurada para ese evento.',
        ];
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Acepta un arreglo JSON, arreglo de campos o string separado por comas/saltos de línea.
     *
     * @return list<string>|null
     */
    private function normalizeFieldList(mixed $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return null;
            }

            if (str_starts_with($trimmed, '[')) {
                try {
                    $decoded = json_decode($trimmed, true, 16, JSON_THROW_ON_ERROR);
                    if (is_array($decoded)) {
                        $raw = $decoded;
                    }
                } catch (\JsonException) {
                    $raw = preg_split('/[\r\n,]+/', $trimmed) ?: [];
                }
            } else {
                $raw = preg_split('/[\r\n,]+/', $trimmed) ?: [];
            }
        }

        if (! is_array($raw)) {
            return null;
        }

        $clean = [];
        foreach ($raw as $item) {
            if (is_string($item)) {
                $v = trim($item);
                if ($v !== '') {
                    $clean[] = $v;
                }
            }
        }

        return $clean === [] ? null : array_values(array_unique($clean));
    }
}
