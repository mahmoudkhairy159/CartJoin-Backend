<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\Admin\Faq;

use Modules\Faqs\App\resources\BaseFaqResource;
use Modules\Faqs\App\Support\FaqContent;

class FaqResource extends BaseFaqResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'tenant_id' => $this->tenant_id,
            'tenant_name' => $this->whenLoaded('tenant', fn () => $this->tenant?->name),
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'created_by' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
                'email' => $this->createdBy->email,
                'image_url' => $this->createdBy->image_url,
            ]),
            'updated_by' => $this->whenLoaded('updatedBy', fn () => [
                'id' => $this->updatedBy->id,
                'name' => $this->updatedBy->name,
                'email' => $this->updatedBy->email,
                'image_url' => $this->updatedBy->image_url,
            ]),

            'translations' => FaqContent::prepareAnswers($this->getTranslationsArray()),
            'translation_status' => FaqContent::translationStatus($this->resource),
        ]);
    }
}
