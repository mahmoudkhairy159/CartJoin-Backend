<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Faqs\App\Models\FaqCategory;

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
    public function toggleIsActive(int $id, int $tenantId): bool;

    public function setPublication(int $id, int $tenantId, bool $active): FaqCategory;

    public function publicList(int $tenantId, int $perPage, array $filters = []): LengthAwarePaginator;

    public function publicDetail(int $id, int $tenantId): FaqCategory;
}
