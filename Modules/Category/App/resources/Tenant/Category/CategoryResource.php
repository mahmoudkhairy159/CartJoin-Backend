<?php

namespace Modules\Category\App\resources\Tenant\Category;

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
            'image' => $this->image,
            'image_url' => $this->image_url,
            'icon' => $this->icon,
            'icon_url' => $this->icon_url,
            'name' => $this->name,
            'slug' => $this->slug,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'description' => $this->description,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'name' => $this->parent->name,
            ] : null),
            'children' => static::collection(
                $this->relationLoaded('childrenRecursive')
                    ? $this->childrenRecursive
                    : $this->whenLoaded('activeChildrenRecursive')
            ),

            'translations' => $this->getTranslationsArray(),
        ];
    }
}
