<?php

namespace Modules\Category\App\resources\Vendor\Category;

use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'icon_url' => $this->icon_url,
            'sort_order' => $this->sort_order,
            'children' => CategoryResource::collection(
                $this->relationLoaded('activeChildrenRecursive')
                    ? $this->activeChildrenRecursive
                    : $this->whenLoaded('childrenRecursive')
            ),
        ];
    }
}
