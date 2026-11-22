<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-005 — flip a boolean flag platform-wide or for one tenant.
 *
 * The registry validates the key from the route. Only the legacy write route
 * accepts a target tenant in the body. Explicit scope routes use the path to
 * select which row the platform administrator can change.
 */
class UpdateFeatureFlagRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'is_enabled' => ['required', 'boolean'],
            'tenant_id' => $this->routeIs('admin-api.feature-flags.update')
                ? ['nullable', 'integer', 'exists:tenants,id']
                : ['missing'],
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
