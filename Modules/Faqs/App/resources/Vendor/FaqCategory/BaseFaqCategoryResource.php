<?php

namespace Modules\Faqs\App\resources\Vendor\FaqCategory;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseFaqCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
        ];
    }
}
