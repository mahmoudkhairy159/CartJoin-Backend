<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Settings\App\Http\Requests\Concerns\ValidatesShippingOrigin;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-002 (Admin surface) — a Platform Admin may write ANY registered
 * tenant key for ANY tenant. The tenant is addressed by the route's {id}
 * segment; `tenant_id` in the body is never read.
 */
class UpdateTenantSettingRequest extends BaseFormRequest
{
    use ValidatesShippingOrigin;

    public function rules(): array
    {
        $rules = [];

        foreach (array_keys($this->except(['tenant_id'])) as $key) {
            if (SettingsRegistry::has(SettingsRegistry::SCOPE_TENANT, (string) $key)) {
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
                if (! SettingsRegistry::has(SettingsRegistry::SCOPE_TENANT, (string) $key)) {
                    $validator->errors()->add(
                        (string) $key,
                        __('settings::app.validation.unknown-key', ['key' => (string) $key])
                    );
                }
            }

            $this->validateShippingOrigin($validator);
        });
    }

    /**
     * Strip `tenant_id` even if a client sends it — the target tenant comes
     * from the route, never the body (Constitution Principle I).
     *
     * @return array<string, mixed>
     */
    public function validatedSettings(): array
    {
        return $this->safe()->except(['tenant_id']);
    }
}
