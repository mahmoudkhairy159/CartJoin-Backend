<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Admin\TenantVendor;

use Illuminate\Http\Resources\Json\JsonResource;

class TenantVendorResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'status' => $this->status,
            'commission_percentage' => $this->commission_percentage,
            'approved_by_id' => $this->approved_by_id,
            'approved_by_type' => $this->approved_by_type,
            'approved_at' => $this->approved_at,
            'first_approved_by_id' => $this->first_approved_by_id,
            'first_approved_by_type' => $this->first_approved_by_type,
            'first_approved_at' => $this->first_approved_at,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Relationships
            'vendor' => $this->whenLoaded('vendor', function () {
                return [
                    'id' => $this->vendor->id,
                    'name' => $this->vendor->name,
                    'slug' => $this->vendor->slug,
                    'logo_url' => $this->vendor->logo_url,
                ];
            }),
            'tenant' => $this->whenLoaded('tenant', function () {
                return [
                    'id' => $this->tenant->id,
                    'name' => $this->tenant->name,
                ];
            }),
        ];
    }
}
