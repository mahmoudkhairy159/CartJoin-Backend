<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\Vendor\App\Contracts\SellerPlacementRepositoryInterface;
use stdClass;

final class SellerPlacementRepository extends VendorWorkspaceRepository implements SellerPlacementRepositoryInterface
{
    public function vendorForLink(int $tenantId, int $linkId, bool $lockTenant = false): int
    {
        if ($lockTenant) {
            $this->lockStore($tenantId);
        }

        return (int) $this->tenantLink($tenantId, $linkId)->vendor_id;
    }

    public function pageForSeller(int $tenantId, int $vendorId): LengthAwarePaginator
    {
        return $this->sellerPlacements($tenantId, $vendorId)->orderByDesc('id')
            ->paginate(20, ['id', 'product_id', 'amount', 'currency_id', 'starts_at', 'ends_at', 'verified_at', 'cancelled_at']);
    }

    /** A sponsored slot and its unique payment reference span all sellers in the store. */
    public function overlaps(int $tenantId, string $startsAt, string $endsAt, bool $verifiedOnly = false): bool
    {
        return DB::table('seller_placements')->where('tenant_id', $tenantId)->whereNull('cancelled_at')
            ->when($verifiedOnly, fn ($query) => $query->whereNotNull('verified_at'))
            ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)->exists();
    }

    public function paymentReferenceExists(int $tenantId, string $reference): bool
    {
        return DB::table('seller_placements')->where('tenant_id', $tenantId)->where('payment_reference', $reference)->exists();
    }

    public function publishedProductId(int $tenantId, int $vendorId, int $productId): int
    {
        return (int) Product::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->published()->findOrFail($productId)->id;
    }

    public function storeCurrencyId(int $tenantId): ?int
    {
        $currency = DB::table('tenant_settings')->where('tenant_id', $tenantId)->value('currency_id');

        return $currency === null ? null : (int) $currency;
    }

    public function book(
        int $tenantId, int $vendorId, int $productId, int $currencyId, int $actorId,
        string $amount, string $startsAt, string $endsAt,
    ): int {
        return DB::table('seller_placements')->insertGetId([
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'product_id' => $productId,
            'currency_id' => $currencyId, 'amount' => $amount, 'created_by' => $actorId,
            'starts_at' => $startsAt, 'ends_at' => $endsAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function lockPlacement(int $tenantId, int $vendorId, int $id): stdClass
    {
        return $this->sellerPlacements($tenantId, $vendorId)->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    public function markVerified(int $tenantId, int $vendorId, int $id, int $actorId, string $reference): void
    {
        $this->sellerPlacements($tenantId, $vendorId)->where('id', $id)->update([
            'verified_by' => $actorId, 'verified_at' => now(), 'payment_reference' => $reference, 'updated_at' => now(),
        ]);
    }

    public function markCancelled(int $tenantId, int $vendorId, int $id, ?int $actorId): void
    {
        $query = $this->sellerPlacements($tenantId, $vendorId)->where('id', $id);
        $query->firstOrFail();
        $query->whereNull('cancelled_at')->update([
            'cancelled_at' => now(), 'cancelled_by' => $actorId, 'updated_at' => now(),
        ]);
    }

    public function visibleProducts(int $tenantId, string $now): Collection
    {
        return Product::query()->where('products.tenant_id', $tenantId)->published()
            ->whereHas('variants', fn ($variants) => $variants->matchingShopOptions(['inStock' => true]))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('seller_placements as placement')
                ->whereColumn('placement.tenant_id', 'products.tenant_id')->whereColumn('placement.vendor_id', 'products.vendor_id')
                ->whereColumn('placement.product_id', 'products.id')->whereNotNull('placement.verified_at')
                ->whereNull('placement.cancelled_at')->where('placement.starts_at', '<=', $now)->where('placement.ends_at', '>', $now))
            ->with('translations')->limit(1)->get();
    }

    private function sellerPlacements(int $tenantId, int $vendorId): Builder
    {
        return DB::table('seller_placements')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId);
    }
}
