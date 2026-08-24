<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\TenantSetting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * The registry-registered columns of a tenant_settings row.
 *
 * Built by iterating the registry rather than hand-listing fields, so a new
 * tenant key appears on the API the moment it is registered — and a column
 * that is NOT registered (the Review/Seo module columns) never leaks onto this
 * surface by accident.
 *
 * The two DERIVED columns are the deliberate exception: `timezone` and
 * `tax_rate` are unregistered (so they cannot be written) but are still worth
 * reading, so they are added explicitly here.
 */
class BaseTenantSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            // Derived, read-only — see TenantSettingObserver / TaxObserver.
            'timezone' => $this->resource->timezone,
            'tax_rate' => $this->resource->tax_rate,
        ];

        foreach (SettingsRegistry::all(SettingsRegistry::SCOPE_TENANT) as $key => $definition) {
            $type = SettingsRegistry::type(SettingsRegistry::SCOPE_TENANT, $key);
            $value = $this->resource->getAttribute($key);

            $data[$key] = $type === null || $value === null
                ? $value
                : $type->cast((string) $value);
        }

        return $data;
    }
}
