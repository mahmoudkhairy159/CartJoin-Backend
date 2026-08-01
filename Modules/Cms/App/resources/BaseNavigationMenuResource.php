<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseNavigationMenuResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'location' => $this->location,
            'is_active' => $this->is_active,

            // Current-locale values, resolved by astrotomic.
            'name' => $this->name,
            'slug' => $this->slug,

            // Ordering is guaranteed by the items() relation itself.
            'items' => $this->whenLoaded(
                'items',
                fn () => NavigationMenuItemResource::collection($this->items),
            ),

            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
