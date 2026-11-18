<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Tenant\TenantBranch;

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
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'address' => $this->whenLoaded('address', function () {
                return new BranchAddressResource($this->address);
            }),
            // Locale-keyed map, matching the write payload shape.
            'translations' => $this->getTranslationsArray(),
            'phone' => $this->phone,
            'email' => $this->email,
            'tenant' => $this->whenLoaded('tenant', function () {
                return [
                    'id' => $this->tenant->id,
                    'name' => $this->tenant->name,
                    'slug' => $this->tenant->slug,
                    'email' => $this->tenant->email,
                    'phone' => $this->tenant->phone,
                    'image_url' => $this->tenant->image_url,
                ];
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
