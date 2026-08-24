<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Tenant\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Settings\App\Http\Requests\Concerns\ValidatesShippingOrigin;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-002 (Tenant surface) — a Tenant Admin may write only the registry
 * keys flagged `tenant_writable`, and only for their OWN tenant (the id is
 * resolved from guard context by the controller; a `tenant_id` in the body is
 * stripped, never honoured).
 *
 * A registered-but-not-tenant-writable key (e.g. `payment_gateway`,
 * `vendor_product_auto_publish`) is a 422 here, not a silent drop — the caller
 * is told the write was refused rather than believing it succeeded.
 */
class UpdateTenantSettingRequest extends BaseFormRequest
{
    use ValidatesShippingOrigin;

    public function rules(): array
    {
        $rules = [];

        foreach (array_keys($this->except(['tenant_id'])) as $key) {
            if (SettingsRegistry::isTenantWritable((string) $key)) {
                $rules[$key] = SettingsRegistry::rules(SettingsRegistry::SCOPE_TENANT, (string) $key);
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $payload = $this->except(['tenant_id']);

            if ($payload === []) {
                $validator->errors()->add(
                    'settings',
                    __('settings::app.validation.empty-payload')
                );

                return;
            }

            foreach (array_keys($payload) as $key) {
                $key = (string) $key;

                if (! SettingsRegistry::has(SettingsRegistry::SCOPE_TENANT, $key)) {
                    $validator->errors()->add(
                        $key,
                        __('settings::app.validation.unknown-key', ['key' => $key])
                    );

                    continue;
                }

                if (! SettingsRegistry::isTenantWritable($key)) {
                    $validator->errors()->add(
                        $key,
                        __('settings::app.validation.not-tenant-writable', ['key' => $key])
                    );
                }
            }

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
