<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

class DuplicatePayoutReferenceException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.duplicate-reference';

    public static function forReference(string $reference): self
    {
        return new self(sprintf(
            'A paid payout with transfer reference "%s" already exists for this tenant/provider.',
            $reference,
        ));
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
