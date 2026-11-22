<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\FeatureFlag;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Settings\App\Support\SettingsRegistry;

class FeatureFlagResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'display_name' => SettingsRegistry::get(
                SettingsRegistry::SCOPE_FEATURE_FLAGS,
                (string) $this->key
            )['display_name'] ?? $this->key,
            // null tenant_id is the platform-wide default row, not a missing
            // value — surfaced explicitly so the admin UI can group by scope.
            'tenant_id' => $this->tenant_id,
            'scope' => $this->tenant_id === null ? 'platform' : 'tenant',
            'deprecated' => true,
            'status' => 'retired',
            'writable' => false,
            'is_enabled' => (bool) $this->is_enabled,
            'updated_at' => $this->updated_at,
        ];
    }
}
