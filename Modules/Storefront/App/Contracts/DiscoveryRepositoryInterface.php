<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Models\DiscoveryOffer;
use Modules\Storefront\App\Models\DiscoveryStore;

interface DiscoveryRepositoryInterface
{
    public function product(int $tenantId, int $id): ?Product;

    public function catalog(int $tenantId, string $search, int $page, int $perPage): LengthAwarePaginator;

    public function productNames(int $tenantId, array $productIds): array;

    public function publishedProduct(int $tenantId, int $id): ?Product;

    public function publishedStockedProducts(int $tenantId, array $productIds): Collection;

    public function availableVariant(int $tenantId, int $productId): ?ProductVariant;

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

    public function workspaceOffers(int $tenantId, ?int $vendorId, int $page, int $perPage): LengthAwarePaginator;

    public function workspaceStore(int $tenantId): ?DiscoveryStore;

    public function vendorOptedIn(int $tenantId, int $vendorId): bool;

    public function consentingVendorIds(int $tenantId, array $vendorIds): Collection;

    public function recordVendorConsent(int $tenantId, int $vendorId, bool $optIn): void;

    public function withdrawPayloads(int $tenantId, ?int $vendorId = null): void;

    public function lockPublication(int $tenantId, ?int $productId, bool $create = false): DiscoveryStore|DiscoveryOffer|null;

    public function savePublication(DiscoveryStore|DiscoveryOffer $row, array $changes): void;

    public function discoveryTenants(array $tenantIds): Collection;

    public function approvedStore(int $tenantId): ?DiscoveryStore;

    public function approvedCandidates(int $tenantId, array $offerIds): Collection;

    public function reconciliationIds(int $tenantId): iterable;

    public function lockApprovedOffer(int $tenantId, int $offerId): ?DiscoveryOffer;
}
