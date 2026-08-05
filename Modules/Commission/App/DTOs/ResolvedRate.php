<?php

declare(strict_types=1);

namespace Modules\Commission\App\DTOs;

use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Enums\CommissionRuleType;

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
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'value' => $this->value,
            'source' => $this->source->value,
            'rule_id' => $this->ruleId,
            'priority' => $this->priority,
            'specificity' => $this->specificity,
            'trace' => $this->trace,
        ];
    }
}
