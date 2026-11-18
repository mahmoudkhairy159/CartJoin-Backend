<?php

declare(strict_types=1);

namespace Modules\Category\App\resources\Vendor\Category;

use Modules\Category\App\resources\BaseCategoryResource;

class CategoryResource extends BaseCategoryResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            // Readable parent (id + translated name) for the list/detail
            // Parent columns — mirrors the Admin/Tenant resources. Only
            // present when the controller eager-loads `parent`.
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'name' => $this->parent->name,
            ] : null),

            'children' => static::collection(
                $this->relationLoaded('activeChildrenRecursive')
                    ? $this->activeChildrenRecursive
                    : $this->whenLoaded('childrenRecursive')
            ),
        ]);
    }
}
