<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Tenant\TenantSetting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Core\App\Enums\ConfigValueType;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * Tenant-surface view of the acting tenant's own settings.
 *
 * Each field carries `writable`, so a tenant admin UI can render admin-only
 * terms (vendor auto-publish) and the observer-derived columns (`timezone`,
 * `tax_rate`) read-only instead of offering an edit that would come back 422.
 */
class TenantSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Derived columns are unregistered (they cannot be written) but are
        // still surfaced, flagged writable=false like any admin-only key.
        $settings = [
            'timezone' => [
                'value' => $this->resource->timezone,
                'type' => ConfigValueType::STRING->value,
                'display_name' => 'Timezone (derived from shipping origin country)',
                'writable' => false,
                'source' => 'derived',
            ],
            'tax_rate' => [
                'value' => $this->resource->tax_rate,
                'type' => ConfigValueType::NUMBER->value,
                'display_name' => 'Tax Rate (derived from active tax)',
                'writable' => false,
                'source' => 'derived',
            ],
        ];

        foreach (SettingsRegistry::all(SettingsRegistry::SCOPE_TENANT) as $key => $definition) {
            $type = SettingsRegistry::type(SettingsRegistry::SCOPE_TENANT, $key);
            $value = $this->resource->getAttribute($key);

            $settings[$key] = [
                'value' => $type === null || $value === null ? $value : $type->cast((string) $value),
                'type' => $definition['type'],
                'display_name' => $definition['display_name'] ?? $key,
                'writable' => SettingsRegistry::isTenantWritable($key),
                'source' => match (true) {
                    $key === 'allow_guest_checkout' => 'storefront',
                    ! SettingsRegistry::isTenantWritable($key) => 'platform',
                    $value === null => 'default',
                    default => 'tenant',
                },
            ];
        }

        return [
            'tenant_id' => $this->tenant_id,
            'settings' => $settings,
        ];
    }
}
