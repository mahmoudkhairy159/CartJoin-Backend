<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface FaqServiceInterface extends BaseServiceInterface
{
    /**
     * Find a single FAQ scoped to a specific tenant.
     * Throws ModelNotFoundException if not found or wrong tenant (→ 404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = []): Model;

    /**
     * Toggle the is_active status of a FAQ.
     * When $tenantId is provided, the lookup is tenant-scoped.
     */
    public function toggleIsActive(int $id, int $tenantId): bool;

    /**
     * Reorder FAQs by updating sort_order according to the given ordered IDs.
     *
     * @param  array<int, int>  $orderedIds
     */
    public function reorder(array $orderedIds, int $tenantId): void;
}
