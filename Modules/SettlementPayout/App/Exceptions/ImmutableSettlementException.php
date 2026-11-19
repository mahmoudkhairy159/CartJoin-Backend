<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

final class ImmutableSettlementException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.immutable-statement';

    public function __construct()
    {
        parent::__construct(__('settlementpayout::app.errors.immutable-statement'));
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
