<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Services\TenantSettingService;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * REQ-032-009 — import a settings payload onto a tenant, for onboarding.
 *
 * Two mutually exclusive input modes:
 *   - `settings` — an inline map from a previous export's `settings` block.
 *   - `source_tenant_id` — clone another tenant's current settings. This is
 *     the actual onboarding flow (stand a new tenant up from a template
 *     tenant) and avoids a round trip through the export endpoint.
 *
 * Every key is validated against the registry exactly as a normal write would
 * be, so an import can never introduce a value a direct `PUT` would refuse.
 * `version` is checked when present: a payload from a future format is
 * rejected rather than partially applied.
 */
class ImportTenantSettingRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [
            'version' => ['sometimes', 'integer'],
            'settings' => ['required_without:source_tenant_id', 'array'],
            'source_tenant_id' => ['required_without:settings', 'integer', 'exists:tenants,id'],
        ];

        foreach (array_keys($this->input('settings', [])) as $key) {
            if (SettingsRegistry::has(SettingsRegistry::SCOPE_TENANT, (string) $key)) {
                $rules['settings.'.$key] = SettingsRegistry::rules(
                    SettingsRegistry::SCOPE_TENANT,
                    (string) $key
                );
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('settings') && $this->filled('source_tenant_id')) {
                $validator->errors()->add(
                    'settings',
                    __('settings::app.validation.import-ambiguous-source')
                );

                return;
            }

            $version = $this->input('version');

            if ($version !== null && (int) $version > TenantSettingService::EXPORT_VERSION) {
                $validator->errors()->add(
                    'version',
                    __('settings::app.validation.import-version-unsupported', [
                        'version' => (string) $version,
                        'supported' => (string) TenantSettingService::EXPORT_VERSION,
                    ])
                );

                return;
            }

            $settings = $this->input('settings');

            if (! is_array($settings)) {
                return;
            }

            if ($settings === []) {
                $validator->errors()->add(
                    'settings',
                    __('settings::app.validation.empty-payload')
                );

                return;
            }

            foreach (array_keys($settings) as $key) {
                if (! SettingsRegistry::has(SettingsRegistry::SCOPE_TENANT, (string) $key)) {
                    $validator->errors()->add(
                        'settings.'.$key,
                        __('settings::app.validation.unknown-key', ['key' => (string) $key])
                    );
                }
            }
        });
    }

    /**
     * The settings map to apply, resolving `source_tenant_id` to that tenant's
     * current settings when that mode was used.
     *
     * Returns an empty array when the source tenant has no settings row — the
     * controller maps that to a 404 rather than reporting a successful import
     * of nothing.
     *
     * @return array<string, mixed>
     */
    public function settingsToApply(): array
    {
        $sourceTenantId = $this->input('source_tenant_id');

        if ($sourceTenantId !== null) {
            $export = app(TenantSettingServiceInterface::class)->export((int) $sourceTenantId);

            return $export['settings'] ?? [];
        }

        return $this->safe()->input('settings', []);
    }
}
