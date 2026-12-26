<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Product\App\Models\ProductVariant;
use Modules\User\App\Models\User;

interface StockWatchRepositoryInterface
{
    public function activeBuyer(int $tenantId, int $userId): ?User;

    public function forTenant(int $tenantId): Builder;

    public function variant(int $tenantId, int $variantId): ?ProductVariant;

    public function balances(int $tenantId): Builder;
}
