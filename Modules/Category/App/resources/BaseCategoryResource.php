<?php

declare(strict_types=1);

namespace Modules\Category\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared base resource for Category across all four surfaces (Admin, Tenant,
 * Vendor, User). Surface-specific resources extend this and add their own
 * extras (tenant_id, timestamps, parent, tenant, children, translations, etc.).
 *
 * Note: this deviates from the per-surface Base{Entity}Resource precedent in
 * Faqs/Tenant/Currency/Settings. The Category module has four near-identical
 * resources and benefits from a single shared base.
 */
class BaseCategoryResource extends JsonResource
{
    /**
     * Return the fields common to every Category resource surface.
     *
     * `parent_name` is a flat convenience mirror of `parent.name`, present on
     * every surface whenever the repository's REQUIRED_WITH eager load has
     * run (it always does — see CategoryRepository) — clients that only need
     * a readable parent label don't have to reach into the `parent` object.
     */
    protected function baseFields(): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'parent_name' => $this->whenLoaded('parent', fn () => $this->parent?->name),
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'icon_url' => $this->icon_url,
            'sort_order' => $this->sort_order,
            'children_count' => $this->whenCounted('children'),
        ];
    }
}
