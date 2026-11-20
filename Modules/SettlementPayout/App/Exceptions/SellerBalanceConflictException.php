<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class SellerBalanceConflictException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.seller-balance-conflict';

    protected function statusCode(): int
    {
        return 409;
    }
}
