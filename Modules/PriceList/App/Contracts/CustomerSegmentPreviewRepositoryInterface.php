<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

interface CustomerSegmentPreviewRepositoryInterface
{
    public function storeCurrency(int $tenantId): ?object;

    public function countMatches(int $tenantId, CarbonImmutable $after, CarbonImmutable $until, int $minimumOrders, ?string $minimumNetSpend, ?int $currencyId): int;

    public function matchingCustomers(int $tenantId, CarbonImmutable $after, CarbonImmutable $until, int $minimumOrders, ?string $minimumNetSpend, ?int $currencyId): Builder;
}
