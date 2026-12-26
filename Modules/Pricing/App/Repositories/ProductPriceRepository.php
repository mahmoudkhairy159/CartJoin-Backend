<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Pricing\App\Contracts\ProductPriceRepositoryInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Pricing\App\Models\ProductPrice;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

class ProductPriceRepository extends CustomBaseRepository implements ProductPriceRepositoryInterface
{
    public function model(): string
    {
        return ProductPrice::class;
    }

    /**
     * No file uploads on price rows.
     */
    public function fileFields(): array
    {
        return [];
    }

    public function tenantExists(int $tenantId): bool
    {
        return Tenant::query()->whereKey($tenantId)->exists();
    }

    public function quoteProductId(PriceContext $ctx, int $variantId, bool $allowUndatedStoreProduct = false): ?int
    {
        $productId = ProductVariant::query()->whereKey($variantId)
            ->where('product_variants.tenant_id', $ctx->tenantId)->where('product_variants.is_active', 1)
            ->whereHas('product', fn (Builder $product) => $product->where('products.tenant_id', $ctx->tenantId)
                ->when($ctx->vendorId !== null, fn (Builder $query) => $query
                    ->where(fn (Builder $owner) => $owner->whereNull('products.vendor_id')->orWhere('products.vendor_id', $ctx->vendorId)))
                ->where(function (Builder $visibility) use ($allowUndatedStoreProduct): void {
                    $visibility->where(fn (Builder $published) => $published->published());
                    // CartItem::issues preserves active, store-owned catalog rows from before publication dates.
                    if ($allowUndatedStoreProduct) {
                        $visibility->orWhere(fn (Builder $legacy) => $legacy->whereNull('products.vendor_id')
                            ->whereNull('products.published_at')->where('products.status', ProductStatus::ACTIVE->value));
                    }
                }))
            ->value('product_id');

        return $productId === null ? null : (int) $productId;
    }

    public function regularTier(PriceContext $ctx, int $variantId, DateTimeInterface $evaluatedAt, bool $allowVendor): ?string
    {
        $tiers = ProductPrice::query()
            ->where('variant_id', $variantId)
            ->where('tenant_id', $ctx->tenantId)
            ->where('type', ProductPriceType::REGULAR)
            ->where('min_quantity', '<=', $ctx->quantity)
            ->where(fn (Builder $query) => $query->whereNull('start_at')->orWhere('start_at', '<=', $evaluatedAt))
            ->where(fn (Builder $query) => $query->whereNull('end_at')->orWhere('end_at', '>=', $evaluatedAt));

        if ($ctx->vendorId !== null && $allowVendor) {
            $tiers->where(fn (Builder $query) => $query->whereNull('vendor_id')->orWhere(
                fn (Builder $vendor) => $vendor->where('vendor_id', $ctx->vendorId)->whereHas('variant',
                    fn (Builder $variant) => $variant->where('product_variants.tenant_id', $ctx->tenantId)
                        ->matchingShopOptions([])
                        ->whereHas('product', fn (Builder $product) => $product->where('products.tenant_id', $ctx->tenantId)
                            ->where('products.vendor_id', $ctx->vendorId)->published())),
            ));
            $tiers->orderByRaw('CASE WHEN vendor_id IS NULL THEN 0 ELSE 1 END DESC');
        } else {
            $tiers->whereNull('vendor_id');
        }

        $tier = $tiers->orderByDesc('min_quantity')->value('price');

        return $tier === null ? null : (string) $tier;
    }

    public function variantPrice(int $tenantId, int $variantId): ?string
    {
        $price = ProductVariant::query()->whereKey($variantId)
            ->where('tenant_id', $tenantId)->where('is_active', 1)->value('price');

        return $price === null ? null : (string) $price;
    }
}
