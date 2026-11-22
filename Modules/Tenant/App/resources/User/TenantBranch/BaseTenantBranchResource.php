<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\User\TenantBranch;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\resources\Admin\BranchAddress\BranchAddressResource;

class BaseTenantBranchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_default' => $this->default_for_tenant_id !== null,
            'is_pickup_point' => $this->is_pickup_point,
            'working_hours' => $this->working_hours ?? [],
            'name' => $this->name,
            'slug' => $this->slug,
            'address' => $this->whenLoaded('address', function () {
                return new BranchAddressResource($this->address);
            }),
            'phone' => $this->phone,
            'email' => $this->email,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
