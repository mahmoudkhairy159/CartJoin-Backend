<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface FaqServiceInterface extends BaseServiceInterface
{
    /**
     * Toggle the is_active status of a FAQ.
     */
    public function toggleIsActive(int $id): bool;

    /**
     * Reorder FAQs by updating sort_order according to the given ordered IDs.
     *
     * @param  array<int, int>  $orderedIds
     */
    public function reorder(array $orderedIds): void;
}
