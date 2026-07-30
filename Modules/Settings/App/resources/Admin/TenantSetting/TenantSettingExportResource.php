<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\TenantSetting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A portable settings snapshot (REQ-032-009).
 *
 * The `settings` block is exactly the shape the import endpoint accepts, so an
 * export response can be replayed verbatim against another tenant with no
 * reshaping by the caller.
 */
class TenantSettingExportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $export = (array) $this->resource;

        return [
            'version' => $export['version'] ?? null,
            'exported_at' => $export['exported_at'] ?? null,
            'source_tenant_id' => $export['source_tenant_id'] ?? null,
            'settings' => $export['settings'] ?? [],
        ];
    }
}
