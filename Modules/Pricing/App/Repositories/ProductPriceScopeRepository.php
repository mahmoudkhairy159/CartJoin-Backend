<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Pricing\App\Contracts\ProductPriceScopeRepositoryInterface;
use Modules\Pricing\App\Models\ProductPrice;
use Modules\Product\App\Models\ProductVariant;
use Modules\Vendor\App\Enums\TenantVendorStatus;

final class ProductPriceScopeRepository implements ProductPriceScopeRepositoryInterface
{
    public function price(int $tenantId, ?int $vendorId, int $id, bool $lock = false): ?ProductPrice
    {
        // Tenant staff manage all prices in their catalog, including seller tiers.
        return ProductPrice::query()->where('tenant_id', $tenantId)
            ->when($vendorId !== null, fn ($query) => $query->where('vendor_id', $vendorId))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->find($id);
    }

    public function lockApprovedVendor(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)->lockForUpdate()->first(['id']) !== null;
    }

    public function lockVariant(int $tenantId, ?int $vendorId, int $variantId): bool
    {
        return ProductVariant::query()
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.id', $variantId)
            ->where('product_variants.tenant_id', $tenantId)
            ->where('products.tenant_id', $tenantId)
            ->when($vendorId !== null, fn ($query) => $query->where('products.vendor_id', $vendorId))
            ->lockForUpdate()->first(['product_variants.id']) !== null;
    }
}
