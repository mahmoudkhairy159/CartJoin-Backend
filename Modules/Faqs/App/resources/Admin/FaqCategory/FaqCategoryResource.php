<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\Admin\FaqCategory;

use Modules\Faqs\App\resources\BaseFaqCategoryResource;
use Modules\Faqs\App\Support\FaqContent;

class FaqCategoryResource extends BaseFaqCategoryResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'tenant_id' => $this->tenant_id,
            'tenant_name' => $this->whenLoaded('tenant', fn () => $this->tenant?->name),
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'faqs_count' => $this->when(isset($this->faqs_count), $this->faqs_count),
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'translations' => $this->getTranslationsArray(),
            'translation_status' => FaqContent::translationStatus($this->resource),
            'is_general' => (bool) $this->is_general,
        ]);
    }
}
