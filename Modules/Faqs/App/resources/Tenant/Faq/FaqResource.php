<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\Tenant\Faq;

use Modules\Faqs\App\resources\BaseFaqResource;

class FaqResource extends BaseFaqResource
{
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'translations' => $this->getTranslationsArray(),
        ]);
    }
}
