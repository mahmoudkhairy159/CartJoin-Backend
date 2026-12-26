<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

interface DiscoveryRepositoryInterface
{
    public function stores(int $tenantId): Builder;

    public function offers(int $tenantId, ?int $vendorId = null): Builder;

    public function product(int $tenantId, int $id): ?Product;

    public function catalog(int $tenantId, string $search, int $page, int $perPage): LengthAwarePaginator;

    public function productNames(int $tenantId, array $productIds): array;

    public function publishedProduct(int $tenantId, int $id): ?Product;

    public function publishedStockedProducts(int $tenantId, array $productIds): Collection;

    public function availableVariant(int $tenantId, int $productId): ?ProductVariant;

    public function vendorConsents(int $tenantId): \Illuminate\Database\Query\Builder;

    public function approvedVendor(int $tenantId, int $vendorId): bool;

    public function sourceHash(int $tenantId, int $productId, bool $lock = false): ?string;

    public function sourceSnapshots(Collection $offers): array;

    public function reviewReceipt(int $tenantId, ?int $productId, int $status, string $notes, int $adminId, ?string $sourceHash): void;

    public function reconcileTargets(): Collection;

    public function candidates(int $after, int $limit): Collection;

    public function storeCandidates(int $after, int $limit): Collection;

    public function purchases(int $userId, int $page, int $perPage): LengthAwarePaginator;

    public function storeName(int $tenantId): array;

    public function storeNames(array $tenantIds): array;

    public function approvedPurchaseOrigins(array $tenantIds): array;

    public function vendorName(int $vendorId): array;

    public function vendorNames(array $vendorIds): array;

    public function tenantInMaintenance(int $tenantId): bool;

    public function reviewQueue(int $page, int $perPage): array;
}
