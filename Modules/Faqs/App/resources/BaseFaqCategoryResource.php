<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared base resource for FaqCategory across all four surfaces (Admin, Tenant,
 * Vendor, User). Surface-specific resources extend this and add their own
 * extras (tenant_id, sort_order, is_active, faqs_count, timestamps, etc.).
 *
 * Mirrors the pattern established by BaseBrandResource (038-brand-audit)
 * and BaseCategoryResource (033-category-audit).
 */
class BaseFaqCategoryResource extends JsonResource
{
    /**
     * Return the fields common to every FaqCategory resource surface.
     *
     * Intersection of Admin, Tenant, Vendor, and User FaqCategoryResource outputs:
     *   id, name, slug
     */
    protected function baseFields(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
        ];
    }
}
