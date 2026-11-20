<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Vendor\TenantVendor;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-portal tenant-workspace discovery resource (vendor-api guard).
 *
 * Shapes one `approved` `tenant_vendors` row into the minimal fields the
 * frontend needs to populate a workspace switcher and attach `X-Tenant-ID`
 * on every subsequent request. Only `approved` rows ever reach this resource
 * (enforced by `TenantVendorService::listApprovedByVendorId()`) — pending/
 * suspended/rejected relationships are never exposed here, consistent with
 * the anti-enumeration posture `ResolveVendorTenantMiddleware` enforces
 * elsewhere on this guard.
 */
class TenantVendorWorkspaceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'tenant_vendor_id' => $this->id,
            'status' => $this->status,
            'commission_percentage' => $this->commission_percentage,
            'approved_at' => $this->approved_at,
            'tenant' => $this->whenLoaded('tenant', function () {
                return [
                    'id' => $this->tenant->id,
                    'code' => $this->tenant->code,
                    'name' => $this->tenant->translate()?->name ?? $this->tenant->code,
                    'logo_url' => $this->tenant->image_url,
                ];
            }),
        ];
    }
}
