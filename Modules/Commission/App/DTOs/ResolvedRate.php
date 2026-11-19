<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Support\CommissionMath;

/**
 * The result of deterministic rule resolution. Immutable; carries every
 * piece of evidence needed to explain the calculation later.
 */
final readonly class ResolvedRate
{
    /**
     * @param  array<int, array<string, mixed>>  $trace  Ordered tiers consulted.
     */
    public function __construct(
        public CommissionRuleType $type,
        public string $value,
        public CommissionResolutionSource $source,
        public ?int $ruleId,
        public int $priority,
        public int $specificity,
        public array $trace,
        public ?int $currencyId = null,
        public ?string $fixedAmount = null,
        public ?string $minimumAmount = null,
        public ?string $effectiveFrom = null,
        public ?string $effectiveUntil = null,
        public ?string $asOf = null,
    ) {
        if (CommissionMath::cmp($value, '0') < 0
            || ($type === CommissionRuleType::PERCENTAGE && CommissionMath::cmp($value, '100') > 0)) {
            throw InvalidTenantRelationshipException::for('rule_value', 0);
        }
        if (($fixedAmount !== null && ($type !== CommissionRuleType::PERCENTAGE || CommissionMath::cmp($fixedAmount, '0') < 0))
            || ($minimumAmount !== null && CommissionMath::cmp($minimumAmount, '0') < 0)) {
            throw InvalidTenantRelationshipException::for('rule_value', 0);
        }
        if (($fixedAmount !== null || $minimumAmount !== null) && $currencyId === null) {
            throw InvalidTenantRelationshipException::for('currency', 0);
        }
    }

    public static function fromArray(array $rate): self
    {
        return new self(
            CommissionRuleType::from($rate['type']),
            $rate['value'],
            CommissionResolutionSource::from($rate['source']),
            $rate['rule_id'],
            $rate['priority'],
            $rate['specificity'],
            $rate['trace'],
            $rate['currency_id'] ?? null,
            $rate['fixed_amount'] ?? null,
            $rate['minimum_amount'] ?? null,
            $rate['effective_from'] ?? null,
            $rate['effective_until'] ?? null,
            $rate['as_of'] ?? null,
        );
    }

    /** @return array<string, int|string|null> */
    public function terms(): array
    {
        return [
            'type' => $this->type->value,
            'value' => $this->value,
            'currency_id' => $this->currencyId,
            'fixed_amount' => $this->fixedAmount,
            'minimum_amount' => $this->minimumAmount,
            'effective_from' => $this->effectiveFrom,
            'effective_until' => $this->effectiveUntil,
            'as_of' => $this->asOf,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->terms() + [
            'source' => $this->source->value,
            'rule_id' => $this->ruleId,
            'priority' => $this->priority,
            'specificity' => $this->specificity,
            'trace' => $this->trace,
        ];
    }
}
