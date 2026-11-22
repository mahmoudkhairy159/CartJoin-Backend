<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\TenantBranch;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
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
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'address' => $this->whenLoaded('address', function () {
                return new BranchAddressResource($this->address);
            }),
            'phone' => $this->phone,
            'email' => $this->email,
            // Locale-keyed map — `{"en": {"name": …, "slug": …}, "ar": {…}}` —
            // the same shape the detail resource emits and the same shape the
            // write payload accepts, so a list row round-trips into an edit
            // form without reshaping.
            'translations' => $this->getTranslationsArray(),
            'created_by' => $this->whenLoaded('createdBy', function () {
                return $this->createdBy ? [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'type' => Str::snake(class_basename($this->createdBy)),
                ] : null;
            }),
            'updated_by' => $this->whenLoaded('updatedBy', function () {
                return $this->updatedBy ? [
                    'id' => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'type' => Str::snake(class_basename($this->updatedBy)),
                ] : null;
            }),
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
