<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class PayoutRecoveryConflictException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.recovery-conflict';

    protected function statusCode(): int
    {
        return 409;
    }
}
