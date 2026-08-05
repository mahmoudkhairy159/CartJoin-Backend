<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class IneligibleApprovalException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.ineligible-approval';

    public static function reason(string $reason): self
    {
        $instance = new self($reason);
        $instance->errorCode = 'settlement-payout.ineligible-approval';

        return $instance;
    }
}
