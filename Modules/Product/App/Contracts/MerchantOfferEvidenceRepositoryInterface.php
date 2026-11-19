<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

interface MerchantOfferEvidenceRepositoryInterface
{
    public function available(): bool;

    public function rolloutAt(): ?string;

    public function retainOrigin(Product $product, bool $test, string $time): void;

    public function origin(int $tenantId, int $productId): ?object;

    public function eligible(int $tenantId, int $productId): bool;

    public function productForVariant(ProductVariant $variant): ?Product;

    public function otherPositiveVariantExists(ProductVariant $variant): bool;

    public function retainOffer(array $row): void;

    public function observations(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $asOf): Collection;

    public function legacyCount(int $tenantId, ?int $vendorId): int;

    public function testCount(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $asOf): int;

    public function products(int $tenantId, int $afterId): Collection;

    public function tenants(int $afterId): array;
}
