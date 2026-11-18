<?php

declare(strict_types=1);

namespace Modules\Category\App\resources\User\Category;

use Modules\Category\App\resources\BaseCategoryResource;

class CategoryResource extends BaseCategoryResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'children' => static::collection(
                $this->relationLoaded('activeChildrenRecursive')
                    ? $this->activeChildrenRecursive
                    : $this->whenLoaded('childrenRecursive')
            ),
        ]);
    }
}
