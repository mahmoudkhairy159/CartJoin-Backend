<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

use Modules\Pricing\App\Models\ProductPrice;

interface ProductPriceScopeRepositoryInterface
{
    public function price(int $tenantId, ?int $vendorId, int $id, bool $lock = false): ?ProductPrice;

    public function lockApprovedVendor(int $tenantId, int $vendorId): bool;

    public function lockVariant(int $tenantId, ?int $vendorId, int $variantId): bool;
}
