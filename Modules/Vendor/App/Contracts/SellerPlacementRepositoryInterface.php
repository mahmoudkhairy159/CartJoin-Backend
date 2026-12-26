<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use stdClass;

interface SellerPlacementRepositoryInterface
{
    public function vendorForLink(int $tenantId, int $linkId, bool $lockTenant = false): int;

    public function pageForSeller(int $tenantId, int $vendorId): LengthAwarePaginator;

    public function overlaps(int $tenantId, string $startsAt, string $endsAt, bool $verifiedOnly = false): bool;

    public function paymentReferenceExists(int $tenantId, string $reference): bool;

    public function publishedProductId(int $tenantId, int $vendorId, int $productId): int;

    public function storeCurrencyId(int $tenantId): ?int;

    public function book(
        int $tenantId, int $vendorId, int $productId, int $currencyId, int $actorId,
        string $amount, string $startsAt, string $endsAt,
    ): int;

    public function lockPlacement(int $tenantId, int $vendorId, int $id): stdClass;

    public function markVerified(int $tenantId, int $vendorId, int $id, int $actorId, string $reference): void;

    public function markCancelled(int $tenantId, int $vendorId, int $id, ?int $actorId): void;

    public function visibleProducts(int $tenantId, string $now): Collection;
}
