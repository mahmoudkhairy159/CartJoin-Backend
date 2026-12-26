<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Modules\Review\App\Models\ProductRatingSummary;

interface ProductRatingSummaryRepositoryInterface
{
    public function recompute(int $tenantId, int $productId): ProductRatingSummary;

    public function findForProduct(int $tenantId, int $productId): ?ProductRatingSummary;
}
