<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface FaqCategoryServiceInterface extends BaseServiceInterface
{
    /**
     * Toggle the is_active status of a FAQ category.
     */
    public function toggleIsActive(int $id): bool;
}
