<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\TenantSetting;

use Illuminate\Http\Request;

/**
 * Admin detail view of one tenant's settings — the registry fields plus the
 * audit metadata a Platform Admin needs when investigating configuration
 * drift (REQ-032-007). The Tenant surface's own resource omits these.
 */
class TenantSettingResource extends BaseTenantSettingResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'created_by_type' => $this->created_by_type,
            'created_by_id' => $this->created_by_id,
            'updated_by_type' => $this->updated_by_type,
            'updated_by_id' => $this->updated_by_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ]);
    }
}
