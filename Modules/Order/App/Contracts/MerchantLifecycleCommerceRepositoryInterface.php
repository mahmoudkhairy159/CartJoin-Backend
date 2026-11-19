<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonImmutable;

interface MerchantLifecycleCommerceRepositoryInterface
{
    public function rolloutAt(string $source): ?string;

    public function placements(int $tenantId, ?int $vendorId, CarbonImmutable $asOf, int $after): array;

    public function bindings(int $tenantId, array $ids, CarbonImmutable $asOf): array;

    public function receipts(int $tenantId, array $ids, CarbonImmutable $asOf): array;
}
