<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

use Modules\SettlementPayout\App\Models\SettlementLine;

class ImmutableSettlementLineException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.immutable-line';

    public function __construct(SettlementLine $line)
    {
        parent::__construct(sprintf(
            'Settlement line #%d is immutable because its settlement is closed or later.',
            $line->id ?? 0,
        ));
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
