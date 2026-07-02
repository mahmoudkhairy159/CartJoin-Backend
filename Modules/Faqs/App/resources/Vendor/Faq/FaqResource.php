<?php

namespace Modules\Faqs\App\resources\Vendor\Faq;

use Illuminate\Http\Resources\Json\JsonResource;

class FaqResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'faq_category_id' => $this->faq_category_id,
            'question' => $this->question,
            'answer' => $this->answer,
            'sort_order' => $this->sort_order,

            'faq_category' => $this->whenLoaded('faqCategory', fn () => [
                'id' => $this->faqCategory->id,
                'name' => $this->faqCategory->name,
            ]),
        ];
    }
}
