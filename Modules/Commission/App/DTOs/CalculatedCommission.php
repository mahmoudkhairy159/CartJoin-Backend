<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use Modules\Commission\App\Enums\CommissionRuleType;

/**
 * The calculated commission amount, with the rate and base that produced it.
 */
final readonly class CalculatedCommission
{
    public function __construct(
        public CommissionBase $base,
        public string $amount,
        public ?string $percentage,
        public CommissionRuleType $type,
        public string $value,
        public int $currencyId,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'base' => $this->base->toArray(),
            'amount' => $this->amount,
            'percentage' => $this->percentage,
            'type' => $this->type->value,
            'value' => $this->value,
            'currency_id' => $this->currencyId,
        ];
    }
}
