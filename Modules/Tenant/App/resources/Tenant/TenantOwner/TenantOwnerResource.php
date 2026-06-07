<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Tenant\TenantOwner;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\resources\Tenant\Tenant\TenantResource;

class TenantOwnerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'tenant_id'     => $this->tenant_id,
            'name'          => $this->name,
            'title'         => $this->title,
            'image_url'         => $this->image_url,
            'phone'         => $this->phone,
            'email'         => $this->email,
            'status'        => $this->status,
            'created_at'    => $this->created_at,
            'updated_at'    => $this->updated_at,

            // Relationships
            'tenant'        => $this->whenLoaded('tenant', function () {
                return new TenantResource($this->tenant);
            }),

            // Audit fields
            'created_by'    => $this->whenLoaded('createdBy', function () {
                return $this->createdBy ? [
                    'id'   => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'type' => \Illuminate\Support\Str::snake(class_basename($this->createdBy)),
                    'image_url' => $this->createdBy?->image_url,
                ] : null;
            }),
            'updated_by'    => $this->whenLoaded('updatedBy', function () {
                return $this->updatedBy ? [
                    'id'   => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'type' => \Illuminate\Support\Str::snake(class_basename($this->updatedBy)),
                    'image_url' => $this->updatedBy?->image_url,
                ] : null;
            }),
        ];
    }
}
