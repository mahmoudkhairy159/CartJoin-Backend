<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Contracts\MerchantOfferEvidenceRepositoryInterface;
use Modules\Product\App\Models\MerchantOfferObservation;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

final class MerchantOfferEvidenceRepository extends CustomBaseRepository implements MerchantOfferEvidenceRepositoryInterface
{
    public function model(): string
    {
        return MerchantOfferObservation::class;
    }

    public function available(): bool
    {
        return Schema::hasTable('merchant_offer_rollout') && Schema::hasTable('merchant_product_origins')
            && Schema::hasTable('merchant_offer_observations') && Schema::hasTable('merchant_offer_legacy_scopes');
    }

    public function rolloutAt(): ?string
    {
        return $this->available() ? DB::table('merchant_offer_rollout')->where('id', 1)->value('recorded_at') : null;
    }

    public function retainOrigin(Product $product, bool $test, string $time): void
    {
        DB::table('merchant_product_origins')->insertOrIgnore(['tenant_id' => (int) $product->tenant_id,
            'product_id' => (int) $product->id, 'vendor_id' => $product->vendor_id, 'is_test' => (int) $test, 'recorded_at' => $time]);
    }

    public function origin(int $tenantId, int $productId): ?object
    {
        return DB::table('merchant_product_origins')->where('tenant_id', $tenantId)->where('product_id', $productId)->first();
    }

    public function eligible(int $tenantId, int $productId): bool
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

        return Product::query()->where('products.tenant_id', $tenantId)->whereKey($productId)->published()->exists();
    }

    public function retainOffer(array $row): void
    {
        DB::table('merchant_offer_observations')->insertOrIgnore($row);
    }

    public function productForVariant(ProductVariant $variant): ?Product
    {
        return Product::query()->where('tenant_id', $variant->tenant_id)->whereKey($variant->product_id)->first();
    }

    public function otherPositiveVariantExists(ProductVariant $variant): bool
    {
        return ProductVariant::query()->where('tenant_id', $variant->tenant_id)->where('product_id', $variant->product_id)
            ->where('id', '!=', $variant->id)->where('is_active', 1)->where('price', '>', 0)->exists();
    }

    public function observations(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $asOf): Collection
    {
        return DB::table('merchant_offer_observations')->where('tenant_id', $tenantId)
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->where('occurred_at', '>=', $inceptionAt->utc()->format('Y-m-d H:i:s.u'))
            ->where('occurred_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u'))
            ->where('recorded_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u'))
            ->where('is_test', 0)->orderBy('occurred_at')->orderBy('id')->limit(1)->get();
    }

    public function legacyCount(int $tenantId, ?int $vendorId): int
    {
        return (int) DB::table('merchant_offer_legacy_scopes')->where('tenant_id', $tenantId)
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))->sum('legacy_count');
    }

    public function testCount(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $asOf): int
    {
        return DB::table('merchant_offer_observations')->where('tenant_id', $tenantId)
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))->where('is_test', 1)
            ->where('occurred_at', '>=', $inceptionAt->utc()->format('Y-m-d H:i:s.u'))
            ->where('occurred_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u'))
            ->where('recorded_at', '<', $asOf->utc()->format('Y-m-d H:i:s.u'))->count();
    }

    public function products(int $tenantId, int $afterId): Collection
    {
        return Product::query()->where('tenant_id', $tenantId)->where('id', '>', $afterId)->orderBy('id')->limit(201)->get();
    }

    public function tenants(int $afterId): array
    {
        return DB::table('products')->where('tenant_id', '>', $afterId)->select('tenant_id')->distinct()
            ->orderBy('tenant_id')->limit(100)->pluck('tenant_id')->map(fn ($id): int => (int) $id)->all();
    }
}
