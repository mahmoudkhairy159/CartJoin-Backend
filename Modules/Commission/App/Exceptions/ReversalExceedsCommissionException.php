<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

class ReversalExceedsCommissionException extends CommissionConfigurationException
{
    public function __construct(
        public readonly int $commissionId,
        public readonly string $attempted,
        public readonly string $remaining,
    ) {
        parent::__construct(
            __('commission::app.errors.reversal-exceeds-commission')
            .' [commission_id='.$commissionId.', attempted='.$attempted.', remaining='.$remaining.']'
        );
    }
}
