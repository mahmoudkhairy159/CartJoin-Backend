<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

use Modules\SettlementPayout\App\Enums\PayoutStatus;

class InvalidPayoutTransitionException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.invalid-payout-transition';

    public static function make(PayoutStatus $from, string $action): self
    {
        return new self(sprintf(
            'A payout in status "%s" cannot be %s.',
            $from->value,
            $action,
        ));
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
