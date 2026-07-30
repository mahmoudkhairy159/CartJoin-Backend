<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-001 — typed validation for platform settings writes.
 *
 * Two rules that must both hold, and the second is the one Core's equivalent
 * request gets wrong: an UNREGISTERED key is a 422, not a silent no-op. Core's
 * UpdateCoreConfigRequest builds rules only for known keys, so a typo'd key
 * passes validation and is then dropped by the repository — the caller gets a
 * 200 for a write that never happened. That failure mode is closed here by
 * validating the key SET before validating the values.
 */
class UpdatePlatformSettingRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        foreach (array_keys($this->all()) as $key) {
            if (SettingsRegistry::has(SettingsRegistry::SCOPE_PLATFORM, (string) $key)) {
                $rules[$key] = SettingsRegistry::rules(SettingsRegistry::SCOPE_PLATFORM, (string) $key);
            }
        }

        return $rules;
    }

    /**
     * Reject any key that is not in the registry, and reject an empty payload.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $payload = $this->all();

            if ($payload === []) {
                $validator->errors()->add(
                    'settings',
                    __('settings::app.validation.empty-payload')
                );

                return;
            }

            foreach (array_keys($payload) as $key) {
                if (! SettingsRegistry::has(SettingsRegistry::SCOPE_PLATFORM, (string) $key)) {
                    $validator->errors()->add(
                        (string) $key,
                        __('settings::app.validation.unknown-key', ['key' => (string) $key])
                    );
                }
            }
        });
    }
}
