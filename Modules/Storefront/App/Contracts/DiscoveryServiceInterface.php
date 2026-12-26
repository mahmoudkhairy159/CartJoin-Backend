<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

interface DiscoveryServiceInterface
{
    public function browse(int $after = 0, int $perPage = 24, string $keyword = ''): array;

    public function browseStores(int $after = 0, int $perPage = 24, string $keyword = ''): array;

    public function assertApprovedVendor(int $tenantId, int $vendorId): void;

    public function workspace(int $tenantId, ?int $vendorId = null, int $page = 1, int $perPage = 20): array;

    public function catalog(int $tenantId, string $search, int $page, int $perPage = 20): array;

    public function optInStore(int $tenantId, array $input): array;

    public function optInOffer(int $tenantId, int $productId, bool $optIn): array;

    public function vendorConsent(int $tenantId, int $vendorId, bool $optIn): array;

    public function review(int $tenantId, ?int $productId, bool $approved, string $notes, int $adminId, int $revision, ?string $sourceHash = null): array;

    public function reviewQueue(int $page = 1, int $perPage = 20): array;

    public function reconcile(int $tenantId): void;

    public function queueReconciliation(): void;

    public function purchases(int $userId, int $page, int $perPage = 20): array;

    /**
     * BE-3: the tenant's approved, validated storefront origin
     * (`https://host`, no trailing slash), or null when the tenant has no
     * approved storefront URL. Consumers (e.g. Payment) build buyer-facing
     * return URLs from it — the origin is owner-controlled and platform
     * moderated exactly like the purchase payload's `storefront_origin`.
     */
    public function storefrontOrigin(int $tenantId): ?string;
}
