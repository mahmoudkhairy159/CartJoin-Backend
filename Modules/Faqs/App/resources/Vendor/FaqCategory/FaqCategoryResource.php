<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\Vendor\FaqCategory;

use Modules\Faqs\App\resources\BaseFaqCategoryResource;

class FaqCategoryResource extends BaseFaqCategoryResource
{
    public function toArray($request): array
    {
        return array_merge($this->baseFields(), [
            'sort_order' => $this->sort_order,
        ]);
    }
}
