<?php

declare(strict_types=1);

namespace Modules\Brand\App\resources\Tenant\Brand;

use Modules\Brand\App\resources\BaseBrandResource;

class BrandResource extends BaseBrandResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'image' => $this->image,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'translations' => $this->getTranslationsArray(),
        ]);
    }
}
