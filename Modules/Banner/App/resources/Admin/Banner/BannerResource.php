<?php

declare(strict_types=1);

namespace Modules\Banner\App\resources\Admin\Banner;

use Illuminate\Http\Resources\Json\JsonResource;

class BannerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'image' => $this->image,
            'image_url' => $this->image_url,
            'image_variants' => $this->responsiveSources($this->image),
            'mobile_image' => $this->mobile_image,
            'mobile_image_url' => $this->mobile_image_url,
            'mobile_image_variants' => $this->responsiveSources($this->mobile_image),
            'link_url' => $this->link_url,
            'link_target' => $this->link_target,
            'destination_type' => $this->destination_type?->key(),
            'destination_id' => $this->destination_id,
            'placement' => $this->placement?->value,
            'placement_label' => $this->placement?->label(),
            'placement_key' => $this->placement?->key(),
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'published_is_active' => $this->publishedIsActive(),
            'schedule_state' => $this->scheduleState(),
            'has_unpublished_changes' => $this->hasUnpublishedChanges(),
            'starts_at' => $this->starts_at?->toISO8601String(),
            'ends_at' => $this->ends_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'tenant' => $this->whenLoaded('tenant', fn () => [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ]),
            'created_by' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name ?? null,
                'email' => $this->createdBy->email ?? null,
            ]),
            'updated_by' => $this->whenLoaded('updatedBy', fn () => [
                'id' => $this->updatedBy->id,
                'name' => $this->updatedBy->name ?? null,
                'email' => $this->updatedBy->email ?? null,
            ]),

            'translations' => $this->getTranslationsArray(),
        ];
    }
}
