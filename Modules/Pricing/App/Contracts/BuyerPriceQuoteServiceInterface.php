<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

use Modules\Pricing\App\DTOs\BuyerDisplayQuote;
use Modules\Pricing\App\DTOs\PriceQuote;

interface BuyerPriceQuoteServiceInterface
{
    /**
     * @param  int[]  $variantIds
     * @return list<BuyerDisplayQuote>
     */
    public function display(int $tenantId, ?int $buyerId, array $variantIds, int $quantity, ?int $displayCurrencyId, bool $includeBreaks = false): array;

    public function preview(int $tenantId, ?int $buyerId, int $variantId, int $quantity, ?string $couponCode, string $channel): ?PriceQuote;
}
