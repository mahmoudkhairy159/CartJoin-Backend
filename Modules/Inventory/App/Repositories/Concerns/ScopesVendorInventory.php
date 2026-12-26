<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

trait ScopesVendorInventory
{
    private function vendorVariants(int $tenantId, int $vendorId): Builder
    {
        return DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.tenant_id', $tenantId)
            ->where('products.tenant_id', $tenantId)
            ->where('products.vendor_id', $vendorId);
    }
}
