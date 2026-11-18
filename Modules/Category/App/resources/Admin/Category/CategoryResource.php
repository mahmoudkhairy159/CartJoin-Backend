<?php

declare(strict_types=1);

namespace Modules\Category\App\resources\Admin\Category;

use Modules\Category\App\resources\BaseCategoryResource;

class CategoryResource extends BaseCategoryResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'tenant_id' => $this->tenant_id,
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
            'children' => static::collection(
                $this->relationLoaded('childrenRecursive')
                    ? $this->childrenRecursive
                    : $this->whenLoaded('activeChildrenRecursive')
            ),

            'translations' => $this->getTranslationsArray(),
        ]);
    }
}
