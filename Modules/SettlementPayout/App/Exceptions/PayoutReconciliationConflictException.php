<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class PayoutReconciliationConflictException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.reconciliation-conflict';

    protected function statusCode(): int
    {
        return 409;
    }
}
