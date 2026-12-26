<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Contracts\FlashSaleProductRepositoryInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Models\FlashSaleProposal;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

class FlashSaleProductRepository extends CustomBaseRepository implements FlashSaleProductRepositoryInterface
{
    public function model(): string
    {
        return FlashSaleProduct::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function winningOffer(int $tenantId, int $variantId, DateTimeInterface $evaluatedAt): ?FlashSaleProduct
    {
        return FlashSaleProduct::query()
            ->with('flashSale')
            ->where('tenant_id', $tenantId)
            ->where('variant_id', $variantId)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->withCurrentVendorApproval()
            ->whereHas('variant', fn ($variant) => $variant->where('tenant_id', $tenantId)->where('is_active', 1)
                ->whereHas('product', fn ($product) => $product->where('tenant_id', $tenantId)->published()))
            ->whereHas('flashSale', fn ($sale) => $sale->where('tenant_id', $tenantId)->liveAt($evaluatedAt))
            ->orderBy(FlashSale::query()->select('starts_at')->where('flash_sales.tenant_id', $tenantId)
                ->whereColumn('flash_sales.id', 'flash_sale_products.flash_sale_id'))
            ->orderBy('flash_sale_id')->orderBy('id')
            ->first();

    }

    public function visibleEnrollments(Builder|HasMany $query, int $tenantId): Builder|HasMany
    {
        return $query->where('flash_sale_products.tenant_id', $tenantId)
            ->withCurrentVendorApproval()
            ->where('flash_sale_products.is_active', 1)
            ->whereNull('flash_sale_products.archived_at')
            ->whereHas('variant', fn ($variant) => $variant->where('tenant_id', $tenantId)
                ->where('is_active', 1)->where('price', '>', 0)
                ->whereHas('product', fn ($product) => $product->where('products.tenant_id', $tenantId)->published()));
    }

    public function checkoutBalances(int $tenantId, array $variantIds): Collection
    {
        return InventoryBalance::query()->atCheckoutLocation()
            ->where('tenant_id', $tenantId)->whereIn('variant_id', $variantIds)->get()->keyBy('variant_id');
    }

    public function inTenant(int $tenantId): Builder
    {
        return FlashSaleProduct::query()->where('tenant_id', $tenantId);
    }

    public function variant(int $tenantId, int $variantId): ProductVariant
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)->whereKey($variantId)->firstOrFail();
    }

    public function product(int $tenantId, int $id, bool $published): Product
    {
        return Product::query()->where('tenant_id', $tenantId)->when($published, fn ($products) => $products->published())
            ->whereKey($id)->firstOrFail();
    }

    public function storeEnrollment(FlashSaleProduct $row): void
    {
        if (! $row->save()) {
            throw new \DomainException('Flash sale enrollment could not be saved.');
        }
    }

    public function proposal(FlashSale $sale, int $variantId, int $vendorId): Builder
    {
        return FlashSaleProposal::query()->where('tenant_id', $sale->tenant_id)
            ->where('flash_sale_id', $sale->id)->where('variant_id', $variantId)->where('vendor_id', $vendorId);
    }

    public function enrollment(FlashSale $sale, int $variantId): FlashSaleProduct
    {
        return FlashSaleProduct::query()->where('tenant_id', $sale->tenant_id)
            ->where('flash_sale_id', $sale->id)->where('variant_id', $variantId)->lockForUpdate()->firstOrFail();
    }

    public function incrementWithinLimit(int $tenantId, int $flashSaleProductId, int $quantity): bool
    {
        // Single conditional UPDATE: only succeeds when stock_limit is NULL
        // (unlimited) or the increment would not exceed the cap.
        // Returns true when exactly one row was affected.
        $heldUnits = Schema::hasTable('flash_sale_allocations')
            ? ' + COALESCE((SELECT SUM(a.quantity) FROM flash_sale_allocations a WHERE a.flash_sale_product_id = flash_sale_products.id AND a.tenant_id = flash_sale_products.tenant_id AND a.status IN (1, 2)), 0)'
            : '';
        $affected = DB::table('flash_sale_products')
            ->where('id', $flashSaleProductId)
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->where(fn ($query) => $query->whereNull('stock_limit')
                ->orWhereRaw('sold_count + ?'.$heldUnits.' <= stock_limit', [$quantity]))
            ->increment('sold_count', $quantity);

        return $affected === 1;
    }

    public function deleteEnrollment(FlashSaleProduct $row): void
    {
        if (! $row->delete()) {
            throw new \DomainException('Flash sale enrollment could not be deleted.');
        }
    }
}
