<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

class AmbiguousCommissionRuleException extends CommissionConfigurationException
{
    /**
     * @param  array<int, int>  $ruleIds  The two (or more) conflicting rule ids.
     */
    public static function forRules(array $ruleIds): self
    {
        return new self(
            __('commission::app.errors.ambiguous-rule')
            .' [rule_ids='.implode(',', $ruleIds).']'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return ['category' => 'commission.ambiguous-rule'];
    }
}
