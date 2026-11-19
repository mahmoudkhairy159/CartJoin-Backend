<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

interface BuyerPayableCurrencyInterface
{
    /** @return array{id: int, code: string}|null */
    public function activeCurrency(int $tenantId, int $buyerId): ?array;
}
