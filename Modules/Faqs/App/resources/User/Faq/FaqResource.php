<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\User\Faq;

use Modules\Faqs\App\resources\BaseFaqResource;

class FaqResource extends BaseFaqResource
{
    public function toArray($request): array
    {
        return $this->baseFields();
    }
}
