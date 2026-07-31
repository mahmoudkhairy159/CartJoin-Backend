<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface FaqCategoryServiceInterface extends BaseServiceInterface
{
    /**
     * Find a single FAQ category scoped to a specific tenant.
     * Throws ModelNotFoundException if not found or wrong tenant (→ 404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = []): Model;

    /**
     * Toggle the is_active status of a FAQ category.
     * When $tenantId is provided, the lookup is tenant-scoped.
     */
    public function toggleIsActive(int $id, ?int $tenantId = null): bool;
}
