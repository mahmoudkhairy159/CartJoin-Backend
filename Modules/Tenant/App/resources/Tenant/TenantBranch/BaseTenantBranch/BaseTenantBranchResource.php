<?php

namespace Modules\Tenant\App\resources\Tenant\TenantBranch\BaseTenantBranch;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\resources\Admin\BranchAddress\BranchAddressResource;
use Modules\Tenant\App\resources\Tenant\Tenant\TenantResource;

class BaseTenantBranchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'               => $this->id,
            'tenant_id'        => $this->tenant_id,
            'name'             => $this->name,
            'slug'             => $this->slug,
            'address'          => $this->whenLoaded('address', function () {
                return new BranchAddressResource($this->address);
            }),
            'phone'            => $this->phone,
            'email'            => $this->email,
            'tenant'           => $this->whenLoaded('tenant', function() {
                return new TenantResource($this->tenant);
            }),
            'created_at'       => $this->created_at,
            'updated_at'       => $this->updated_at,
        ];
    }
}
