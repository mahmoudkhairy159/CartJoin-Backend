<?php

namespace Modules\Tenant\App\resources\Admin\TenantBranch;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\resources\Admin\BranchAddress\BranchAddressResource;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantResource;

class TenantBranchResource extends JsonResource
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
            'translations'     => $this->getTranslationsArray(),
            'created_by'        => $this->whenLoaded('createdBy', function() {
                return $this->createdBy ? [
                    'id'   => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'type' => \Illuminate\Support\Str::snake(class_basename($this->createdBy)),
                ] : null;
            }),
            'updated_by'        => $this->whenLoaded('updatedBy', function() {
                return $this->updatedBy ? [
                    'id'   => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'type' => \Illuminate\Support\Str::snake(class_basename($this->updatedBy)),
                ] : null;
            }),
            'tenant'           => $this->whenLoaded('tenant', function() {
                return new BaseTenantResource($this->tenant);
            }),
            'created_at'       => $this->created_at,
            'updated_at'       => $this->updated_at,
        ];
    }
}
