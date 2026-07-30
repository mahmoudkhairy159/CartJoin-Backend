<?php

declare(strict_types=1);

namespace Modules\Brand\App\resources\Admin\Brand;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Brand\App\resources\BaseBrandResource;

class BrandResource extends BaseBrandResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'tenant_id' => $this->tenant_id,
            'image' => $this->image,
            'is_active' => $this->is_active,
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
        ]);
    }
}
