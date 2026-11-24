<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Faqs\App\Support\FaqContent;

/**
 * Shared base resource for Faq across all four surfaces (Admin, Tenant,
 * Vendor, User). Surface-specific resources extend this and add their own
 * extras (tenant_id, is_active, timestamps, translations, etc.).
 *
 * Mirrors the pattern established by BaseBrandResource (038-brand-audit)
 * and BaseCategoryResource (033-category-audit).
 */
class BaseFaqResource extends JsonResource
{
    /**
     * Return the fields common to every Faq resource surface.
     *
     * Intersection of Admin, Tenant, Vendor, and User FaqResource outputs:
     *   id, faq_category_id, question, answer, sort_order, faq_category
     */
    protected function baseFields(): array
    {
        return [
            'id' => $this->id,
            'faq_category_id' => $this->faq_category_id,
            'question' => $this->question,
            'answer' => FaqContent::answerHtml($this->answer),
            'sort_order' => $this->sort_order,

            'faq_category' => $this->whenLoaded('faqCategory', fn () => $this->faqCategory ? [
                'id' => $this->faqCategory->id,
                'name' => $this->faqCategory->name,
            ] : null),
        ];
    }
}
