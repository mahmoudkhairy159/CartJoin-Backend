<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-005 — flip a boolean flag platform-wide or for one tenant.
 *
 * The flag key comes from the route segment, so it is validated here against
 * the registry rather than through a body rule. `tenant_id` IS accepted in the
 * body on this Admin-only surface by design: a Platform Admin is cross-tenant
 * and must be able to target any tenant's override. That is not a Principle I
 * violation — the rule forbids deriving the ACTING tenant from the body, which
 * no admin request does (an admin has no tenant of their own).
 */
class UpdateFeatureFlagRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'is_enabled' => ['required', 'boolean'],
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $key = (string) $this->route('key');

            if (! SettingsRegistry::has(SettingsRegistry::SCOPE_FEATURE_FLAGS, $key)) {
                $validator->errors()->add(
                    'key',
                    __('settings::app.validation.unknown-flag', ['key' => $key])
                );
            }
        });
    }
}
