<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Tenant\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Http\Requests\Concerns\ValidatesRegistryPayload;
use Modules\Settings\App\Http\Requests\Concerns\ValidatesShippingOrigin;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-002 (Tenant surface) — a Tenant Admin may write only the registry
 * keys flagged `tenant_writable`, and only for their OWN tenant (the id is
 * resolved from guard context by the controller; a `tenant_id` in the body is
 * stripped, never honoured).
 *
 * A registered-but-not-tenant-writable key (e.g. `vendor_product_auto_publish`)
 * is a 422 here, not a silent drop — the caller is told the write was refused
 * rather than believing it succeeded. That refusal is this surface's only
 * addition to the shared ValidatesRegistryPayload behaviour, expressed through
 * the trait's isRegistryKeyWritable()/validateRegistryKey() hooks.
 */
class UpdateTenantSettingRequest extends BaseFormRequest
{
    use ValidatesRegistryPayload, ValidatesShippingOrigin;

    protected function registryPath(): string
    {
        return SettingsRegistry::path(SettingsRegistry::SCOPE_TENANT);
    }

    protected function registryUnknownKeyMessage(): string
    {
        return 'settings::app.validation.unknown-key';
    }

    protected function registryEmptyPayloadMessage(): ?string
    {
        return 'settings::app.validation.empty-payload';
    }

    /**
     * @return array<int, string>
     */
    protected function registryIgnoredKeys(): array
    {
        return ['tenant_id'];
    }

    protected function isRegistryKeyWritable(string $key): bool
    {
        return SettingsRegistry::isTenantWritable($key);
    }

    protected function validateRegistryKey(Validator $validator, string $key): void
    {
        if (! SettingsRegistry::isTenantWritable($key)) {
            $validator->errors()->add(
                $key,
                __('settings::app.validation.not-tenant-writable', ['key' => $key])
            );
        }
    }

    public function rules(): array
    {
        return $this->registryRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateRegistryPayload($validator);
            $this->validateShippingOrigin($validator);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedSettings(): array
    {
        return $this->safe()->except(['tenant_id']);
    }
}
