<?php

namespace Modules\Faqs\App\resources\Tenant\Faq;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseFaqResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'faq_category_id' => $this->faq_category_id,
            'question' => $this->question,
            'answer' => $this->answer,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'faq_category' => $this->whenLoaded('faqCategory', fn () => [
                'id' => $this->faqCategory->id,
                'name' => $this->faqCategory->name,
            ]),

        ];
    }
}
