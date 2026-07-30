<?php

declare(strict_types=1);

namespace Modules\Brand\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared base resource for Brand across all four surfaces (Admin, Tenant,
 * Vendor, User). Surface-specific resources extend this and add their own
 * extras (tenant_id, image, is_active, timestamps, translations, etc.).
 *
 * Note: this deviates from the per-surface Base{Entity}Resource precedent in
 * Faqs/Tenant/Currency/Settings. The Brand module has four near-identical
 * resources and benefits from a single shared base, mirroring the pattern
 * established by BaseCategoryResource in 033-category-audit.
 */
class BaseBrandResource extends JsonResource
{
    /**
     * Return the fields common to every Brand resource surface.
     *
     * Intersection of Admin, Tenant, Vendor, and User BrandResource outputs:
     *   id, image_url, website_url, name, slug, description, sort_order
     */
    protected function baseFields(): array
    {
        return [
            'id' => $this->id,
            'image_url' => $this->image_url,
            'website_url' => $this->website_url,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'sort_order' => $this->sort_order,
        ];
    }
}
