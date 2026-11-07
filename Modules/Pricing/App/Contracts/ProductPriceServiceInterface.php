<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface ProductPriceServiceInterface extends BaseServiceInterface
{
    public function hasTenantVariant(int $variantId): bool;

    /**
     * Build a base query scoped for the current request guard:
     *  - tenant surface: vendor_id IS NULL (tenant-owned prices)
     *  - vendor surface: vendor_id = authenticated vendor id
     *  - admin surface: no vendor filter (global oversight)
     */
    public function scopeForCurrentGuard(): Builder;
}
