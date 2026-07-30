<?php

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
     */
    protected function baseFields(): array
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
        ];
    }
}
