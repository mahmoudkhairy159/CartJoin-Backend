<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class PayoutNotAvailableException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.payout-not-available';

    protected function statusCode(): int
    {
        return 409;
    }
}
