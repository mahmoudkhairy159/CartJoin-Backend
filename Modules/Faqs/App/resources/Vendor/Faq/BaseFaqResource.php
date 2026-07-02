<?php

namespace Modules\Faqs\App\resources\Vendor\Faq;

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
            'question' => $this->question,
            'answer' => $this->answer,


            'faq_category' => $this->whenLoaded('faqCategory', fn () => [
                'id' => $this->faqCategory->id,
                'name' => $this->faqCategory->name,
            ]),

        ];
    }
}
