<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

/**
 * A computed reversal — proportional, capped at the remaining commission.
 */
final readonly class ReversalPlan
{
    public function __construct(
        public int $orderItemCommissionId,
        public string $refundedGross,
        public string $ratio,
        public string $reversalAmount,
        public string $alreadyReversed,
        public string $cap,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'order_item_commission_id' => $this->orderItemCommissionId,
            'refunded_gross' => $this->refundedGross,
            'ratio' => $this->ratio,
            'reversal_amount' => $this->reversalAmount,
            'already_reversed' => $this->alreadyReversed,
            'cap' => $this->cap,
        ];
    }
}
