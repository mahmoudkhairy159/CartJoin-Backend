<?php

declare(strict_types=1);

namespace Modules\Pricing\App\DTOs;

final readonly class BuyerDisplayQuote
{
    public function __construct(
        public int $variantId,
        public int $quantity,
        public string $payableUnitAmount,
        public string $payableCurrency,
        public ?string $displayUnitAmount,
        public ?string $displayCurrency,
        public string $evaluatedAt,
        public bool $flashApplied,
        public ?string $flashEndsAt,
        public array $quantityBreaks = [],
    ) {}
}
