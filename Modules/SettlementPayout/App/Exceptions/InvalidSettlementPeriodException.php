<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

final class InvalidSettlementPeriodException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.invalid-period';

    public function __construct()
    {
        parent::__construct(__('settlementpayout::app.errors.invalid-closed-period'));
    }
}
