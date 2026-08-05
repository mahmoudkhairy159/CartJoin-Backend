<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class DuplicateSettlementPeriodException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.duplicate-period';

    public static function forWindow(string $start, string $end): self
    {
        return new self(sprintf(
            'A settlement already exists for the period [%s, %s) for this tenant/vendor/currency.',
            $start,
            $end,
        ));
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
