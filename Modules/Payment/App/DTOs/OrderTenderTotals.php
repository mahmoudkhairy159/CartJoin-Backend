<?php

declare(strict_types=1);

namespace Modules\Payment\App\DTOs;

/** An issued invoice can override the gross basis without changing the surviving orders' tenders. */
final readonly class OrderTenderTotals
{
    public function __construct(
        public string $gross,
        public string $giftCards,
        public string $wallet,
        public string $loyalty,
    ) {}

    public function externalDue(?string $invoiceBasis = null): string
    {
        $tenders = bcadd(bcadd($this->giftCards, $this->wallet, 2), $this->loyalty, 2);
        $due = bcsub($invoiceBasis ?? $this->gross, $tenders, 2);

        return bccomp($due, '0.00', 2) > 0 ? $due : '0.00';
    }
}
