<?php

declare(strict_types=1);

namespace Modules\Category\App\resources\Tenant\Category;

use Modules\Category\App\resources\BaseCategoryResource;

class CategoryResource extends BaseCategoryResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'image' => $this->image,
            'icon' => $this->icon,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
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
        ]);
    }
}
