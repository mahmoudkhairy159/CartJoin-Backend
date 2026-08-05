<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

class CommissionRuleInUseException extends CommissionConfigurationException
{
    public function __construct(public readonly int $ruleId)
    {
        parent::__construct(__('commission::app.errors.rule-in-use').' [rule_id='.$ruleId.']');
    }

    protected function statusCode(): int
    {
        return 409;
    }

    protected function errorKey(): string
    {
        return 'rule';
    }
}
