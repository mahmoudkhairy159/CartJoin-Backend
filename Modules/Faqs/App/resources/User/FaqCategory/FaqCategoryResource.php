<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\User\FaqCategory;

use Modules\Faqs\App\resources\BaseFaqCategoryResource;

class FaqCategoryResource extends BaseFaqCategoryResource
{
    public function toArray($request): array
    {
        return $this->baseFields();
    }
}
